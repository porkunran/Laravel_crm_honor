<?php

namespace App\Domain\Bookings;

use App\Models\Booking;
use App\Models\Payment;
use App\Models\PaymentMilestone;
use Carbon\CarbonImmutable;

/**
 * What has been paid against the plan. Money received fills the milestones from the top,
 * so a part payment or one larger than a milestone needs no manual splitting.
 */
final readonly class BookingLedger
{
    /** @param  list<array{milestone: PaymentMilestone, paid: int, status: string}>  $lines  status is paid, overdue, upcoming or later */
    private function __construct(public array $lines, public int $received, public int $overdue, public int $balance) {}

    public static function for(Booking $booking): self
    {
        $received = (int) $booking->payments->sum(fn (Payment $payment) => $payment->amount);
        $left = $received;
        $overdue = 0;
        $lines = [];

        foreach ($booking->milestones as $milestone) {
            $paid = min($left, $milestone->amount);
            $left -= $paid;
            $status = self::status($milestone, $paid);
            $overdue += $status === 'overdue' ? $milestone->amount - $paid : 0;
            $lines[] = ['milestone' => $milestone, 'paid' => $paid, 'status' => $status];
        }

        return new self($lines, $received, $booking->isActive() ? $overdue : 0, max(0, $booking->agreement_value - $received));
    }

    /** How long the oldest overdue milestone has waited. */
    public function overdueSince(): ?CarbonImmutable
    {
        foreach ($this->lines as $line) {
            if ($line['status'] === 'overdue') {
                return $line['milestone']->due_on;
            }
        }

        return null;
    }

    public function outstanding(PaymentMilestone $milestone): int
    {
        foreach ($this->lines as $line) {
            if ($line['milestone']->is($milestone)) {
                return $milestone->amount - $line['paid'];
            }
        }

        return 0;
    }

    private static function status(PaymentMilestone $milestone, int $paid): string
    {
        return match (true) {
            $paid >= $milestone->amount => 'paid',
            $milestone->due_on === null => 'later',
            $milestone->due_on->lt(today()) => 'overdue',
            $milestone->due_on->lte(today()->addDays(30)) => 'upcoming',
            default => 'later',
        };
    }
}
