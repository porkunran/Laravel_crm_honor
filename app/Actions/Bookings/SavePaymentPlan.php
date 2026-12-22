<?php

namespace App\Actions\Bookings;

use App\Actions\Activities\LogActivity;
use App\Domain\Bookings\BookingLock;
use App\Domain\Support\Money;
use App\Enums\ActivityType;
use App\Models\Booking;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Changes the payment plan of one booking. The milestones must add up to the agreement value. */
class SavePaymentPlan
{
    public function __construct(private readonly LogActivity $log) {}

    /** @param  list<array{id?: int|null, title: string, amount: int, due_on?: string|null}>  $rows */
    public function handle(Booking $booking, array $rows, User $actor): void
    {
        DB::transaction(function () use ($booking, $rows, $actor) {
            $booking = BookingLock::active($booking);
            $gap = $booking->agreement_value - array_sum(array_column($rows, 'amount'));

            if ($gap !== 0) {
                throw ValidationException::withMessages(['milestones' => 'The milestones are '.Money::full(abs($gap)).($gap > 0 ? ' less' : ' more').' than the agreement value of '.Money::full($booking->agreement_value)]);
            }

            $kept = [];

            foreach ($rows as $index => $row) {
                $milestone = $booking->milestones()->findOrNew($row['id'] ?? null);
                $milestone->fill(['sort_order' => $index + 1, 'title' => trim($row['title']), 'amount' => $row['amount'], 'due_on' => ($row['due_on'] ?? null) ?: null]);

                // A new date means a new reminder.
                if ($milestone->isDirty('due_on')) {
                    $milestone->reminded_at = null;
                }

                $booking->milestones()->save($milestone);
                $kept[] = $milestone->id;
            }

            $booking->milestones()->whereKeyNot($kept)->get()->each->delete();
            $this->log->handle($booking->lead, ActivityType::Booking, 'Payment plan updated', $actor, count($rows).' milestones');
        });
    }
}
