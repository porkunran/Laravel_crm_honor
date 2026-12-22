<?php

namespace App\Actions\Bookings;

use App\Domain\Bookings\BookingLedger;
use App\Domain\Support\Money;
use App\Enums\AlertKind;
use App\Enums\LoanStatus;
use App\Enums\PermissionName;
use App\Mail\PaymentDueMessage;
use App\Models\Booking;
use App\Models\Loan;
use App\Models\PaymentMilestone;
use App\Models\User;
use App\Notifications\LeadAlert;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Runs each morning. Payments due within 7 days go to the customer, the executive and the CRM team
 * once; overdue payments are listed every day until they are paid; a loan that has waited more
 * than 15 days for its sanction is raised once.
 */
class SendBookingReminders
{
    public const DAYS_BEFORE = 7;

    public const LOAN_DAYS = 15;

    public function handle(): void
    {
        $this->due();
        $this->overdue();
        $this->loans();
    }

    private function due(): void
    {
        PaymentMilestone::query()->whereNull('reminded_at')->whereBetween('due_on', [today(), today()->addDays(self::DAYS_BEFORE)])->whereHas('booking', fn ($query) => $query->active())
            ->with(['booking.milestones', 'booking.payments', 'booking.customer', 'booking.project', 'booking.lead.owner'])
            ->chunkById(100, function ($milestones) {
                foreach ($milestones as $milestone) {
                    DB::transaction(function () use ($milestone) {
                        if (! PaymentMilestone::query()->whereKey($milestone->id)->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                            return;
                        }

                        $booking = $milestone->booking;
                        $amount = BookingLedger::for($booking)->outstanding($milestone);

                        if ($amount === 0) {
                            return;
                        }

                        $emailed = $booking->customer->email && $booking->customer->do_not_contact_at === null;

                        if ($emailed) {
                            Mail::to($booking->customer->email)->queue((new PaymentDueMessage($milestone, $amount))->afterCommit());
                        }

                        Notification::send($this->peopleFor($booking), new LeadAlert(AlertKind::PaymentDue, "Payment due {$milestone->due_on?->format('d/m')}: {$booking->customer->name}",
                            Money::full($amount)." · {$milestone->title} · {$booking->project->name}, {$booking->unit_label}".($emailed ? '' : ' · Not emailed: tell them yourself.'), route('bookings.show', $booking, absolute: false)));
                    });
                }
            });
    }

    /** One alert per person each day, however many bookings are late. */
    private function overdue(): void
    {
        $late = Booking::query()->active()->whereHas('milestones', fn ($query) => $query->where('due_on', '<', today()))
            ->with(['milestones', 'payments', 'customer', 'lead.owner'])->get()
            ->map(fn (Booking $booking) => ['booking' => $booking, 'amount' => BookingLedger::for($booking)->overdue])
            ->filter(fn (array $row) => $row['amount'] > 0);

        $byPerson = $late->flatMap(fn (array $row) => $this->peopleFor($row['booking'])->map(fn (User $person) => ['person' => $person] + $row))->groupBy(fn (array $row) => $row['person']->id);

        foreach ($byPerson as $rows) {
            $names = $rows->take(3)->map(fn (array $row) => "{$row['booking']->customer->name} ".Money::short($row['amount']))->implode(', ');

            $rows[0]['person']->notify(new LeadAlert(AlertKind::PaymentOverdue, "Overdue payments: {$rows->count()} ".Str::plural('booking', $rows->count()).', '.Money::short((int) $rows->sum('amount')),
                $names.($rows->count() > 3 ? ' and more' : ''), route('bookings.index', ['show' => 'overdue'], absolute: false)));
        }
    }

    private function loans(): void
    {
        Loan::query()->where('status', LoanStatus::Applied)->whereNull('pending_alerted_at')->where('applied_on', '<', today()->subDays(self::LOAN_DAYS))->whereHas('booking', fn ($query) => $query->active())
            ->with(['booking.customer', 'booking.lead.owner'])->get()
            ->each(fn (Loan $loan) => DB::transaction(function () use ($loan) {
                $loan->update(['pending_alerted_at' => now()]);
                Notification::send($this->peopleFor($loan->booking), new LeadAlert(AlertKind::LoanPending, "Loan not sanctioned yet: {$loan->booking->customer->name}",
                    "{$loan->bank} · ".Money::short($loan->amount)." · applied {$loan->applied_on?->format('d/m/Y')}", route('bookings.show', $loan->booking, absolute: false)));
            }));
    }

    /** @return Collection<int, User> the executive and the CRM team */
    private function peopleFor(Booking $booking): Collection
    {
        $this->crmTeam ??= User::permission(PermissionName::ManageBookingDocuments->value)->where('is_active', true)->get()->toBase();

        return $this->crmTeam->concat([$booking->lead->owner])->filter(fn (?User $person) => $person?->is_active)->unique('id')->values();
    }

    /** @var Collection<int, User>|null */
    private ?Collection $crmTeam = null;
}
