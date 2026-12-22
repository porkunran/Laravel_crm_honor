<?php

namespace App\Actions\Imports;

use App\Actions\Customers\RecordConsent;
use App\Domain\Imports\HistoryRows;
use App\Domain\Imports\RowCheck;
use App\Domain\Support\MasterData;
use App\Domain\Support\WorkingHours;
use App\Enums\ActivityType;
use App\Enums\AssignmentRule;
use App\Enums\FollowUpType;
use App\Enums\ImportRowStatus;
use App\Enums\SystemStage;
use App\Jobs\MatchRequirement;
use App\Models\Activity;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\CustomerRequirement;
use App\Models\FollowUp;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Lead;
use App\Models\LeadAssignment;
use App\Models\LeadSource;
use App\Models\LeadStatusChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Writes one lead of the old CRM as it was: its own dates, stage, owner and notes. It is not a new enquiry, so there is
 * no first-response clock, no first call, and none of the events that send alerts.
 */
class ImportHistoryRow
{
    private const FROM = 'Old CRM';

    private ?int $importId = null;

    private ?HistoryRows $rows = null;

    public function __construct(private readonly RecordConsent $consent, private readonly WorkingHours $hours, private readonly MasterData $masterData) {}

    public function handle(Import $import, int $rowId): void
    {
        if ($this->rows === null || $this->importId !== $import->id) {
            [$this->rows, $this->importId] = [new HistoryRows($import->user, $this->hours, $this->masterData, $import->old_names ?? []), $import->id];
        }

        $rows = $this->rows;

        try {
            DB::transaction(function () use ($import, $rowId, $rows) {
                $row = ImportRow::query()->lockForUpdate()->findOrFail($rowId);

                if ($row->status === ImportRowStatus::Ready) {
                    $row->update($this->save($import, $row, $rows->check($row->data ?? [])));
                }
            }, 3);
        } catch (ValidationException $exception) {
            ImportRow::query()->whereKey($rowId)->where('status', ImportRowStatus::Ready)->update(['status' => ImportRowStatus::Failed, 'result' => mb_substr($exception->getMessage(), 0, 300)]);
        }
    }

    /** @return array<string, mixed> */
    private function save(Import $import, ImportRow $row, RowCheck $check): array
    {
        if ($check->problems) {
            return ['status' => ImportRowStatus::Error, 'problems' => $check->problems];
        }

        $data = $check->values;
        $at = CarbonImmutable::parse($data['enquired_at']);
        $isNewCustomer = Customer::withTrashed()->where('primary_phone', $check->matchKey)->doesntExist();
        $customer = $this->customer((string) $check->matchKey, $data, $at, $import->user);

        if ($check->isExisting) {
            return ['status' => ImportRowStatus::Skipped, 'result' => 'This lead is already in the CRM', 'customer_id' => $customer->id];
        }

        $isOpen = $data['stage']->system_meaning->isOpen();
        $open = $isOpen ? $customer->leads()->open()->where('project_id', $data['project_id'])->first() : null;

        if ($open) {
            $this->write($open, $data, $at, $import);
            $last = Activity::query()->where('customer_id', $customer->id)->max('id');
            // Written by the import itself, so undoing that lead's row is still possible.
            ImportRow::query()->where('import_id', $import->id)->where('record_id', $open->id)->where('created_record', true)->update(['last_activity_id' => $last]);

            return ['status' => ImportRowStatus::Imported, 'record_id' => $open->id, 'created_record' => false, 'customer_id' => $customer->id, 'created_customer' => false, 'result' => "Added to open lead {$open->code}, because a customer has one open lead for each project"];
        }

        $lead = $this->lead($customer, $data, $at, $import);
        $this->write($lead, $data, $at, $import);

        if ($isOpen) {
            $this->nextAction($lead, $data, $import);
        } elseif ($data['stage']->system_meaning === SystemStage::Lost && $data['reason_id'] === $this->masterData->option('lost_reason.opted_out')->id) {
            $this->optOut($customer, $lead);
        }

        // Matched to projects like everyone else, without an alert for each old lead.
        MatchRequirement::dispatch((int) $lead->requirement_id, quiet: true)->afterCommit();

        return [
            'status' => ImportRowStatus::Imported, 'record_id' => $lead->id, 'created_record' => true, 'customer_id' => $customer->id, 'created_customer' => $isNewCustomer,
            'result' => "{$data['stage']->label} lead {$lead->code} of {$at->format('d/m/Y')}", 'last_activity_id' => Activity::query()->where('customer_id', $customer->id)->max('id'),
        ];
    }

    /** @param  array<string, mixed>  $data */
    private function customer(string $phone, array $data, CarbonImmutable $at, User $importer): Customer
    {
        $customer = Customer::withTrashed()->createOrFirst(['primary_phone' => $phone], ['name' => trim($data['name']), 'email' => Str::lower($data['email'] ?? '') ?: null]);
        $customer = Customer::withTrashed()->lockForUpdate()->findOrFail($customer->id);

        if ($customer->trashed()) {
            $customer->restore();
        }

        // They have been a customer since their first enquiry.
        if ($customer->created_at->gt($at)) {
            DB::table('customers')->where('id', $customer->id)->update(['created_at' => $at]);
        }

        $consent = $this->consent->handle($customer, Consent::ENQUIRY, LeadSource::withTrashed()->findOrFail($data['source_id'])->name.' · '.self::FROM, $importer);

        if ($consent->given_at->gt($at)) {
            $consent->update(['given_at' => $at]);
        }

        return $customer;
    }

    /** @param  array<string, mixed>  $data */
    private function lead(Customer $customer, array $data, CarbonImmutable $at, Import $import): Lead
    {
        $meaning = $data['stage']->system_meaning;
        $isOpen = $meaning->isOpen();
        $lastContact = $data['last_follow_up'] ? CarbonImmutable::parse($data['last_follow_up']) : null;
        $closed = $isOpen ? null : CarbonImmutable::parse($data['closed_on'] ?? $data['last_follow_up'] ?? $at);
        $changed = $closed ?? $lastContact ?? $at;

        $requirement = new CustomerRequirement(array_intersect_key($data, array_flip(['bhk', 'budget_min', 'budget_max'])) + ['customer_id' => $customer->id]);
        // What a buyer wanted has been met. There is no booking to say so.
        $requirement->forceFill(['is_active' => $meaning !== SystemStage::Won, 'created_at' => $at])->save();
        $requirement->localities()->sync($data['locality_ids']);

        /** @var User|null $owner */
        $owner = $data['owner'];

        // An open lead needs somebody who is still here; without one, managers see it as waiting for an owner.
        if ($isOpen && ! $owner?->is_active) {
            $owner = $customer->owner?->is_active ? $customer->owner : null;
        }

        $lead = new Lead([
            'customer_id' => $customer->id, 'project_id' => $data['project_id'], 'project_unknown' => $data['project_unknown'], 'requirement_id' => $requirement->id, 'source_id' => $data['source_id'],
            'previous_lead_id' => $customer->leads()->where('created_at', '<=', $at)->latest('created_at')->latest('id')->value('id'),
            'owner_id' => $owner?->id, 'created_by' => $import->user_id, 'stage_id' => $data['stage']->id, 'call_status_id' => $data['call_status']?->id, 'missed_calls' => $data['missed_calls'],
            'stage_changed_at' => $changed, 'last_activity_at' => max($changed, $lastContact ?? $at),
            // The day is not known, only that they were called: the enquiry date keeps them in their own month.
            'first_contacted_at' => $meaning === SystemStage::New && ! $data['call_status'] && ! $lastContact ? null : $at,
            'closed_at' => $closed,
            'lost_reason_id' => $meaning === SystemStage::Lost ? $data['reason_id'] : null, 'disqualify_reason_id' => $meaning === SystemStage::Disqualified ? $data['reason_id'] : null,
        ]);
        $lead->forceFill(['is_history' => true, 'created_at' => $at])->save();

        // Files are worked through from the newest enquiry back, so the later lead was here first.
        $later = $customer->leads()->where('created_at', '>', $at)->whereKeyNot($lead->id)->oldest('created_at')->oldest('id')->value('id');
        DB::table('leads')->where('id', $later)->update(['previous_lead_id' => $lead->id]);

        $new = $this->masterData->option('stage.new');
        $this->dated(new LeadStatusChange(['lead_id' => $lead->id, 'to_stage_id' => $new->id]), $at);

        if ($meaning !== SystemStage::New) {
            $this->dated(new LeadStatusChange(['lead_id' => $lead->id, 'from_stage_id' => $new->id, 'to_stage_id' => $lead->stage_id]), $changed);
        }

        if ($owner) {
            $this->dated(new LeadAssignment(['lead_id' => $lead->id, 'to_user_id' => $owner->id, 'assigned_by' => $import->user_id, 'rule' => AssignmentRule::ByHand]), $at);

            if ($customer->owner_id === null && $owner->is_active) {
                $customer->update(['owner_id' => $owner->id]);
            }
        }

        return $lead;
    }

    /**
     * The timeline as it would have been, on the original dates.
     *
     * @param  array<string, mixed>  $data
     */
    private function write(Lead $lead, array $data, CarbonImmutable $at, Import $import): void
    {
        $wanted = new CustomerRequirement(array_intersect_key($data, array_flip(['bhk', 'budget_min', 'budget_max'])));
        $lastContact = $data['last_follow_up'] ? CarbonImmutable::parse($data['last_follow_up']) : null;
        $closed = $data['closed_on'] ? CarbonImmutable::parse($data['closed_on']) : null;
        $source = LeadSource::withTrashed()->findOrFail($data['source_id'])->name;

        $this->activity($lead, ActivityType::Enquiry, "Enquiry: {$source}", implode(' · ', array_filter([$wanted->bhkLabel(), $wanted->budgetLabel()])), $at);

        if ($lastContact) {
            $this->activity($lead, ActivityType::FollowUp, 'Last follow-up', null, $lastContact);
        }

        if ($data['message']) {
            $this->activity($lead, ActivityType::Note, 'Note', $data['message'], $lastContact ?? $closed ?? $at);
        }

        $this->activity($lead, ActivityType::Details, "Imported from {$import->original_name}", implode("\n", $data['old']), CarbonImmutable::now(), $import->user_id);
    }

    /**
     * An open lead is never without a next action: the date from the file, or a look at it by the chosen day.
     *
     * @param  array<string, mixed>  $data
     */
    private function nextAction(Lead $lead, array $data, Import $import): void
    {
        $planned = $data['follow_up'] ? $this->rows?->followUpTime($data['follow_up']) : null;
        $review = ($import->review_on ?? CarbonImmutable::tomorrow())->setTime(10, 0);

        FollowUp::create([
            'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'assigned_to' => $lead->owner_id, 'created_by' => $import->user_id, 'type' => FollowUpType::Call,
            'title' => $planned ? 'Follow-up call' : 'Review old lead', 'due_at' => $planned ?? ($review->isPast() ? $this->hours->clamp(CarbonImmutable::now()->addHour()) : $review),
            // The date was planned by a person, so its reminder is wanted. A review is not worth hundreds of alerts at once.
        ] + ($planned ? [] : ['reminded_at' => now(), 'overdue_alerted_at' => now(), 'overdue_escalated_at' => now()]));
    }

    /** Unless they have enquired again since. */
    private function optOut(Customer $customer, Lead $lead): void
    {
        if ($customer->do_not_contact_at === null && $customer->leads()->where('created_at', '>', $lead->closed_at)->doesntExist() && $customer->leads()->open()->doesntExist()) {
            $customer->update(['do_not_contact_at' => $lead->closed_at]);
            $customer->consents()->whereNull('withdrawn_at')->update(['withdrawn_at' => $lead->closed_at]);
        }
    }

    private function activity(Lead $lead, ActivityType $type, string $title, ?string $body, CarbonImmutable $at, ?int $userId = null): void
    {
        Activity::create(['customer_id' => $lead->customer_id, 'lead_id' => $lead->id, 'user_id' => $userId, 'type' => $type, 'title' => mb_substr($title, 0, 200), 'chip' => self::FROM, 'body' => $body ?: null, 'occurred_at' => $at]);
    }

    private function dated(LeadStatusChange|LeadAssignment $record, CarbonImmutable $at): void
    {
        $record->forceFill(['created_at' => $at])->save();
    }
}
