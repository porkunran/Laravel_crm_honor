<?php

namespace App\Integrations\Pipeline;

use App\Actions\Customers\RecordConsent;
use App\Actions\Leads\CreateLead;
use App\Actions\WhatsApp\ReceiveWhatsAppMessage;
use App\Domain\Intake\Lookups;
use App\Domain\Support\PhoneNumber;
use App\Enums\EventOutcome;
use App\Integrations\Exceptions\NeedsReview;
use App\Integrations\LeadData;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\InboundEvent;
use App\Models\Lead;
use App\Models\LeadSource;
use Illuminate\Support\Str;

/** The part every source shares: normalizes the details, finds the customer and hands over to CreateLead. */
class RecordEnquiry
{
    public function __construct(private readonly CreateLead $createLead, private readonly RecordConsent $consent, private readonly ReceiveWhatsAppMessage $receive) {}

    /** @return array{0: Lead, 1: EventOutcome} */
    public function handle(InboundEvent $event, LeadData $data): array
    {
        $phone = PhoneNumber::toE164($data->phone);
        $email = filter_var(Str::lower(trim((string) $data->email)), FILTER_VALIDATE_EMAIL) ?: null;
        $customer = $this->customer($phone, $email);

        if ($customer === null && $phone === null) {
            throw new NeedsReview(trim((string) $data->phone) === '' ? 'Mobile number missing' : "\"{$data->phone}\" is not a mobile number we can call");
        }

        $name = trim((string) $data->name) ?: ($customer->name ?? throw new NeedsReview('Name missing'));
        $open = $data->isChat && ! $customer?->do_not_contact_at ? $customer?->leads()->open()->orderByDesc('last_activity_at')->orderByDesc('id')->first() : null;

        if ($open) {
            $this->receive->handle($event, $open, (string) $data->message, isFirst: false);

            return [$open, EventOutcome::Message];
        }

        $lead = $this->createLead->handle($this->values($data, $name, $customer->primary_phone ?? (string) $phone, $email), null, null);

        if ($data->agreedToWhatsApp) {
            $this->consent->handle($lead->customer, Consent::WHATSAPP, $data->isChat ? 'Wrote to us on WhatsApp' : (string) $data->formName, null);
        }

        if ($data->isChat) {
            $this->receive->handle($event, $lead, (string) $data->message, isFirst: true);
        }

        return [$lead, match (true) {
            ! $lead->wasRecentlyCreated => EventOutcome::AddedToLead,
            $customer !== null => EventOutcome::ReturningCustomer,
            default => EventOutcome::NewLead,
        }];
    }

    /** By mobile. The email decides only when no usable number came, and only when one customer has it. */
    private function customer(?string $phone, ?string $email): ?Customer
    {
        if ($phone !== null) {
            return Customer::query()->where('primary_phone', $phone)->first();
        }

        $same = $email ? Customer::query()->where('email', $email)->limit(2)->get() : collect();

        return $same->count() === 1 ? $same->first() : null;
    }

    /** @return array{name: string, mobile: string, email: string|null, source_id: int, project_id: int|null, project_unknown: bool, form_name: string|null, message: string|null, bhk: int|null, budget_min: int|null, budget_max: int|null, locality_ids: list<int>} */
    private function values(LeadData $data, string $name, string $mobile, ?string $email): array
    {
        $lookups = new Lookups;
        $asked = $data->projectId ? $lookups->projects()->get($data->projectId) : ($lookups->project($data->projectHint) ?? $lookups->projectIn($data->projectHint));
        $project = $asked?->status->takesEnquiries() ? $asked : null;
        $locality = $lookups->locality($data->locationHint);

        $message = array_filter([
            trim((string) $data->message),
            // A chat's text is its own hint, so it is not repeated.
            $project || $data->isChat || ! ($about = $asked->name ?? $data->projectHint) ? null : 'Asked about: '.$about.($asked ? " ({$asked->status->label()})" : ''),
            $data->locationHint && ! $locality ? "Location: {$data->locationHint}" : null,
        ]);

        return [
            'name' => mb_substr($name, 0, 100), 'mobile' => $mobile, 'email' => $email,
            'source_id' => LeadSource::withTrashed()->where('system_key', $data->sourceKey)->firstOrFail()->id,
            'project_id' => $project?->id, 'project_unknown' => $project === null,
            'form_name' => $data->formName ? mb_substr($data->formName, 0, 150) : null,
            'message' => $message ? mb_substr(implode("\n", $message), 0, 5000) : null,
            'bhk' => $data->bhk, 'budget_min' => $data->budgetMin, 'budget_max' => $data->budgetMax,
            'locality_ids' => $locality ? [$locality] : [],
        ];
    }
}
