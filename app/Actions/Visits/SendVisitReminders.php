<?php

namespace App\Actions\Visits;

use App\Actions\WhatsApp\SendVisitWhatsApp;
use App\Domain\Support\DateText;
use App\Enums\AlertKind;
use App\Enums\VisitStatus;
use App\Jobs\SendVisitReminderOnWhatsApp;
use App\Mail\VisitMessage;
use App\Models\SiteVisit;
use App\Notifications\LeadAlert;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Runs every minute: a day before and 2 hours before a visit, the customer gets an email and the
 * executive an alert with the WhatsApp message one tap away. Each visit is stamped, so it is sent once.
 */
class SendVisitReminders
{
    public function handle(): void
    {
        $this->remind('day_reminder_at', 24, 'tomorrow');
        $this->remind('hours_reminder_at', 2, 'today');
    }

    private function remind(string $stamp, int $hours, string $kind): void
    {
        SiteVisit::query()->where('status', VisitStatus::Scheduled)->whereNull($stamp)->whereBetween('scheduled_at', [now(), now()->addHours($hours)])
            ->with(['customer', 'project', 'assignee'])
            ->chunkById(100, function ($visits) use ($stamp, $hours, $kind) {
                foreach ($visits as $visit) {
                    DB::transaction(function () use ($visit, $stamp, $hours, $kind) {
                        // Claiming the row first means two overlapping runs can't both send.
                        if (! SiteVisit::query()->whereKey($visit->id)->whereNull($stamp)->where('status', VisitStatus::Scheduled)->update([$stamp => now()])) {
                            return;
                        }

                        // Planned or moved inside the window: the customer was told the time just now.
                        if ($visit->updatedInside($hours)) {
                            return;
                        }

                        $emailed = $visit->customer->email && $visit->customer->do_not_contact_at === null;

                        if ($emailed) {
                            Mail::to($visit->customer->email)->queue((new VisitMessage($visit, $kind))->afterCommit());
                        }

                        $messaged = SendVisitWhatsApp::isPossibleFor($visit);

                        if ($messaged) {
                            SendVisitReminderOnWhatsApp::dispatch($visit)->afterCommit();
                        }

                        $visit->assignee?->notify(new LeadAlert(AlertKind::VisitReminder, "Visit {$kind}: {$visit->customer->name}",
                            DateText::moment($visit->scheduled_at)." · {$visit->projectName()} · ".match (true) {
                                $messaged => 'Reminder sent on WhatsApp'.($emailed ? ' and by email.' : '.'),
                                $emailed => 'Reminder emailed. WhatsApp them too.',
                                default => 'No email on file: remind them on WhatsApp.',
                            },
                            route('leads.show', $visit->lead_id, absolute: false)));
                    });
                }
            });
    }
}
