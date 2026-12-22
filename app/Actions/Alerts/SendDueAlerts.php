<?php

namespace App\Actions\Alerts;

use App\Actions\Activities\LogActivity;
use App\Domain\Leads\ManagerResolver;
use App\Domain\Support\DateText;
use App\Enums\ActivityType;
use App\Enums\AlertKind;
use App\Enums\FollowUpStatus;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\User;
use App\Notifications\LeadAlert;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Runs every minute and sends the alerts that depend on the clock. Each row is stamped as
 * its alert goes out, so an alert is sent once even if the scheduler was down for a while.
 */
class SendDueAlerts
{
    private const REMIND_MINUTES = 15;

    private const ESCALATE_DAYS = 2;

    public function __construct(private readonly ManagerResolver $managers, private readonly LogActivity $log) {}

    public function handle(): void
    {
        $this->leads('first_response_due_at', 'first_response_alerted_at', fn (Lead $lead) => $lead->owner,
            fn (Lead $lead) => 'Call them now. '.DateText::relative($lead->created_at).'.');

        $this->leads('first_response_escalates_at', 'first_response_escalated_at', fn (Lead $lead) => $this->managers->for($lead->owner),
            fn (Lead $lead) => 'Still not contacted by '.($lead->owner->name ?? 'anyone').'.');

        $this->followUps('reminded_at', AlertKind::DueSoon, 'Coming up', fn (FollowUp $followUp) => $followUp->assignee,
            fn (Builder $query) => $query->whereBetween('due_at', [now(), now()->addMinutes(self::REMIND_MINUTES)])
                // Not for one that was only just set for a few minutes ahead.
                ->where('created_at', '<', now()->subMinutes(self::REMIND_MINUTES)));

        $this->followUps('overdue_alerted_at', AlertKind::Overdue, 'Overdue', fn (FollowUp $followUp) => $followUp->assignee,
            fn (Builder $query) => $query->where('due_at', '<', now()->subMinutes(self::REMIND_MINUTES)), logMissed: true);

        $this->followUps('overdue_escalated_at', AlertKind::Overdue, 'Overdue for 2 days', fn (FollowUp $followUp) => $this->managers->for($followUp->assignee),
            fn (Builder $query) => $query->where('due_at', '<', now()->subDays(self::ESCALATE_DAYS)));
    }

    /**
     * @param  Closure(Lead): (User|null)  $to
     * @param  Closure(Lead): string  $body
     */
    private function leads(string $due, string $stamp, Closure $to, Closure $body): void
    {
        Lead::query()->open()->whereNull('first_contacted_at')->whereNull($stamp)->where($due, '<=', now())->with(['owner', 'customer', 'project'])
            ->chunkById(100, function ($leads) use ($stamp, $to, $body) {
                foreach ($leads as $lead) {
                    DB::transaction(function () use ($lead, $stamp, $to, $body) {
                        $lead->update([$stamp => now()]);
                        $to($lead)?->notify(new LeadAlert(AlertKind::NotContacted, "Not contacted: {$lead->customer->name}", $body($lead)." · {$lead->projectName()} · {$lead->code}", route('leads.show', $lead, absolute: false)));
                    });
                }
            });
    }

    /**
     * @param  Closure(FollowUp): (User|null)  $to
     * @param  Closure(Builder<FollowUp>): Builder<FollowUp>  $when
     */
    private function followUps(string $stamp, AlertKind $kind, string $word, Closure $to, Closure $when, bool $logMissed = false): void
    {
        $when(FollowUp::query()->where('status', FollowUpStatus::Open)->whereNull($stamp))->with(['assignee', 'customer', 'lead'])
            ->chunkById(100, function ($followUps) use ($stamp, $kind, $word, $to, $logMissed) {
                foreach ($followUps as $followUp) {
                    DB::transaction(function () use ($followUp, $stamp, $kind, $word, $to, $logMissed) {
                        $followUp->update([$stamp => now()]);
                        $to($followUp)?->notify(new LeadAlert($kind, "{$word}: {$followUp->customer->name}", "{$followUp->title} · ".DateText::moment($followUp->due_at), route('leads.show', $followUp->lead_id, absolute: false)));

                        if ($logMissed) {
                            $this->log->handle($followUp->lead, ActivityType::FollowUp, "Follow-up missed: {$followUp->title}", null, null, 'Overdue', ['due_at' => $followUp->due_at->toIso8601String()]);
                        }
                    });
                }
            });
    }
}
