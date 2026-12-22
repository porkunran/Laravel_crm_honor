<?php

namespace App\Actions\Leads;

use App\Actions\Activities\LogActivity;
use App\Actions\FollowUps\FinishFollowUp;
use App\Domain\Leads\LeadLock;
use App\Domain\Support\MasterData;
use App\Domain\Support\Money;
use App\Enums\ActivityType;
use App\Enums\FollowUpStatus;
use App\Enums\SystemStage;
use App\Events\LeadClosed;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Ends a lead: Won with a booking, Lost with a reason, or Disqualified with a reason.
 * The customer and what they need are kept either way.
 */
class CloseLead
{
    public function __construct(
        private readonly MoveToStage $move,
        private readonly FinishFollowUp $finishFollowUp,
        private readonly LogActivity $log,
        private readonly MasterData $masterData,
    ) {}

    /**
     * @param  array{reason_id?: int|null, note?: string|null, project_id?: int|null, unit_label?: string, agreement_value?: int, booking_amount?: int, booked_on?: string, close_others?: bool}  $data
     */
    public function handle(Lead $lead, SystemStage $outcome, array $data, User $actor): Lead
    {
        return DB::transaction(function () use ($lead, $outcome, $data, $actor) {
            $lead = LeadLock::open($lead);

            $attributes = ['closed_at' => now(), 'closed_from_stage_id' => $lead->stage_id, 'first_contacted_at' => $lead->first_contacted_at ?? now()];
            $note = $data['note'] ?? null;

            [$stage, $extra, $title] = match ($outcome) {
                SystemStage::Won => ['stage.won', ['project_id' => $this->bookedProject($lead, $data)], null],
                SystemStage::Lost => ['stage.lost', ['lost_reason_id' => ($reason = $this->reason('lost_reason', $data))->id], "Lost: {$reason->label}"],
                SystemStage::Disqualified => ['stage.disqualified', ['disqualify_reason_id' => ($reason = $this->reason('disqualify_reason', $data))->id], "Disqualified: {$reason->label}"],
                default => throw ValidationException::withMessages(['outcome' => 'Choose Won, Lost or Disqualified']),
            };

            if ($lead->nextFollowUp) {
                $this->finishFollowUp->handle($lead->nextFollowUp, FollowUpStatus::Cancelled, $actor);
            }

            $this->move->handle($lead, $this->masterData->option($stage), $actor, $note, $attributes + $extra, $title);

            if ($outcome === SystemStage::Won) {
                $this->recordBooking($lead, $data, $actor);

                if ($data['close_others'] ?? false) {
                    $this->closeOthers($lead, $actor);
                }
            }

            event(new LeadClosed($lead, $outcome, $actor));

            if (isset($reason) && $reason->system_key === 'lost_reason.opted_out') {
                $this->optOut($lead, $actor);
            }

            return $lead;
        });
    }

    /** @param  array<string, mixed>  $data */
    private function reason(string $group, array $data): MasterDataOption
    {
        $reason = MasterDataOption::query()->whereRelation('group', 'key', $group)->find($data['reason_id'] ?? null);

        return $reason ?? throw ValidationException::withMessages(['reason_id' => 'Choose a reason']);
    }

    /** @param  array<string, mixed>  $data */
    private function bookedProject(Lead $lead, array $data): int
    {
        return $lead->project_id ?? $data['project_id'] ?? throw ValidationException::withMessages(['project_id' => 'Choose the project that was booked']);
    }

    /** @param  array<string, mixed>  $data */
    private function recordBooking(Lead $lead, array $data, User $actor): void
    {
        $booking = Booking::create([
            'lead_id' => $lead->id,
            'customer_id' => $lead->customer_id,
            'project_id' => $lead->project_id,
            'booked_by' => $lead->owner_id ?? $actor->id,
            'unit_label' => $data['unit_label'] ?? '',
            'agreement_value' => $data['agreement_value'] ?? 0,
            'booking_amount' => $data['booking_amount'] ?? 0,
            'booked_on' => $data['booked_on'] ?? now(),
        ]);

        $project = $booking->project->name;

        $this->log->handle($lead, ActivityType::Booking, "Booked: {$project}, {$booking->unit_label}", $actor,
            'Agreement value '.Money::full($booking->agreement_value).' · booking amount '.Money::full($booking->booking_amount).' · '.$booking->booked_on->format('d/m/Y'));
    }

    /** Only leads this person works; a colleague decides about their own. */
    private function closeOthers(Lead $lead, User $actor): void
    {
        $reason = $this->masterData->option('lost_reason.bought_other_project')->id;

        foreach ($lead->customer->leads()->open()->visibleTo($actor)->get() as $other) {
            $this->handle($other, SystemStage::Lost, ['reason_id' => $reason], $actor);
        }
    }

    /** Opting out covers the whole customer, so their other open leads close as well. */
    private function optOut(Lead $lead, User $actor): void
    {
        $customer = $lead->customer;

        if ($customer->do_not_contact_at === null) {
            $customer->update(['do_not_contact_at' => now()]);
            $this->log->handle($customer, ActivityType::Details, 'Do not contact: on', $actor);
        }

        while ($other = $customer->leads()->open()->first()) {
            $this->handle($other, SystemStage::Lost, ['reason_id' => $lead->lost_reason_id], $actor);
        }
    }
}
