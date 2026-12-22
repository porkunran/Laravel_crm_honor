<?php

namespace App\Actions\Visits;

use App\Enums\FollowUpStatus;
use App\Enums\VisitStatus;
use App\Events\VisitChanged;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\SiteVisit;

/**
 * Keeps a visit and the follow-up that stands for it in step, whichever screen planned, moved or
 * replaced it. Called by the follow-up Actions inside their transactions.
 */
class TrackVisit
{
    public function openFor(Lead $lead): ?SiteVisit
    {
        return SiteVisit::query()->where('lead_id', $lead->id)->where('status', VisitStatus::Scheduled)->lockForUpdate()->first();
    }

    /** A follow-up of type Visit was just set: move the open visit to it, or plan a new one. */
    public function planned(Lead $lead, FollowUp $followUp): SiteVisit
    {
        if ($visit = $this->openFor($lead)) {
            $visit->update([
                'follow_up_id' => $followUp->id, 'scheduled_at' => $followUp->due_at, 'assigned_to' => $followUp->assigned_to,
                'confirmed_at' => null, 'day_reminder_at' => null, 'hours_reminder_at' => null,
            ]);
            event(new VisitChanged($visit, 'moved'));

            return $visit;
        }

        $visit = SiteVisit::create([
            'lead_id' => $lead->id, 'customer_id' => $lead->customer_id, 'project_id' => $lead->project_id, 'follow_up_id' => $followUp->id,
            'assigned_to' => $followUp->assigned_to, 'created_by' => $followUp->created_by, 'scheduled_at' => $followUp->due_at,
        ]);
        event(new VisitChanged($visit, 'planned'));

        return $visit;
    }

    /** The follow-up ended without the visit taking place: replaced by a call, or the lead was closed. */
    public function ended(FollowUp $followUp, FollowUpStatus $status): void
    {
        $visit = SiteVisit::query()->where('follow_up_id', $followUp->id)->where('status', VisitStatus::Scheduled)->first();

        if ($visit && $status !== FollowUpStatus::Moved) {
            $visit->update(['status' => VisitStatus::Cancelled, 'closed_at' => now(), 'close_note' => 'Replaced by another next step']);
        }
    }
}
