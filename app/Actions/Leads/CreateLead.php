<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Actions\Customers\RecordConsent;
use App\Actions\Customers\SaveRequirement;
use App\Actions\Partners\ClaimLeadForPartner;
use App\Domain\Leads\NextStep;
use App\Domain\Support\PhoneNumber;
use App\Enums\ActivityType;
use App\Events\EnquiryRepeated;
use App\Models\ChannelPartner;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\CustomerRequirement;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Takes one enquiry from any source. The mobile number decides who it is: a known
 * customer gets a new lead, or a new line on the lead they already have for that project.
 */
class CreateLead
{
    public function __construct(private readonly OpenLead $openLead, private readonly SaveRequirement $saveRequirement, private readonly ClaimLeadForPartner $claimForPartner, private readonly RecordConsent $consent, private readonly LogActivity $log) {}

    /**
     * @param  array{name: string, mobile: string, email?: string|null, source_id: int, channel_partner_id?: int|null, project_id?: int|null, message?: string|null, bhk?: int|null, budget_min?: int|null, budget_max?: int|null, locality_ids?: list<int>, form_name?: string|null, campaign_id?: int|null, project_unknown?: bool}  $data
     * @param  User|null  $owner  who gets it when the customer has no owner yet; by the rules when null
     * @param  bool  $inBulk  one of many from a file: no alert for each, and no first-response clock on an old list
     * @return Lead check wasRecentlyCreated: false means the enquiry was added to a lead that was already open
     */
    public function handle(array $data, ?NextStep $next, ?User $actor, ?User $owner = null, bool $inBulk = false): Lead
    {
        $phone = PhoneNumber::toE164($data['mobile']) ?? throw ValidationException::withMessages(['mobile' => 'Enter a 10-digit mobile number']);

        return DB::transaction(function () use ($data, $phone, $next, $actor, $owner, $inBulk) {
            $customer = Customer::withTrashed()->createOrFirst(['primary_phone' => $phone], ['name' => trim($data['name']), 'email' => Str::lower($data['email'] ?? '') ?: null]);
            $customer = Customer::withTrashed()->lockForUpdate()->findOrFail($customer->id);

            if ($customer->trashed()) {
                $customer->restore();
            }

            if ($customer->do_not_contact_at) {
                throw ValidationException::withMessages(['mobile' => 'This customer asked not to be contacted. Turn that off on their profile first, if they have enquired again.']);
            }

            $this->consent->handle($customer, Consent::ENQUIRY, $this->cameFrom($data), $actor);

            $projectId = $data['project_id'] ?? null;
            $open = $customer->leads()->open()->where('project_id', $projectId)->first();

            if ($open) {
                $this->repeat($open, $data, $actor, $inBulk);
                $this->claim($open, $data, $actor);

                return $open;
            }

            $requirement = $this->saveRequirement->handle($customer, null, $data, null);
            $created = $this->openLead->handle($customer, $projectId, $data['source_id'], $requirement, $data['message'] ?? null, $next, $actor, $customer->leads()->latest('id')->first(),
                owner: $customer->owner_id ? null : $owner, arrival: array_intersect_key($data, array_flip(['form_name', 'campaign_id', 'project_unknown'])), inBulk: $inBulk);
            $this->claim($created, $data, $actor, isNewLead: true);
            $created->wasRecentlyCreated = true;

            return $created;
        }, 3);
    }

    /** @param  array<string, mixed>  $data */
    private function cameFrom(array $data): string
    {
        return implode(' · ', array_filter([LeadSource::withTrashed()->findOrFail($data['source_id'])->name, $data['form_name'] ?? null]));
    }

    /** @param  array<string, mixed>  $data */
    private function repeat(Lead $lead, array $data, ?User $actor, bool $inBulk): void
    {
        $wanted = new CustomerRequirement(array_intersect_key($data, array_flip(['bhk', 'budget_min', 'budget_max'])));

        $this->log->handle($lead, ActivityType::Enquiry, "Enquired again: {$this->cameFrom($data)}", $actor, implode("\n", array_filter([$wanted->bhkLabel(), $wanted->budgetLabel(), $data['message'] ?? null])));

        if (! $inBulk) {
            event(new EnquiryRepeated($lead, $actor));
        }
    }

    /**
     * The enquiry is saved whatever comes of the broker's claim. The same broker sending it again changes nothing.
     *
     * @param  array<string, mixed>  $data
     */
    private function claim(Lead $lead, array $data, ?User $actor, bool $isNewLead = false): void
    {
        $partner = ($data['channel_partner_id'] ?? null) ? ChannelPartner::findOrFail($data['channel_partner_id']) : null;

        if ($partner && $lead->channel_partner_id !== $partner->id && $lead->pendingClaim()->doesntExist()) {
            $this->claimForPartner->handle($lead, $partner, $actor, $isNewLead);
            $lead->refresh();
        }
    }
}
