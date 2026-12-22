<?php

namespace App\Actions\Customers;

use App\Events\RequirementChanged;
use App\Models\Booking;
use App\Models\CustomerRequirement;
use Illuminate\Support\Facades\DB;

/** A booking meets the need behind its lead, so that need is no longer matched. The customer's other needs still are. */
class FulfilRequirement
{
    public function handle(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            $met = $booking->lead->requirement;

            if ($met === null) {
                return;
            }

            // "Add to another project" copies a need. An unchanged copy is the same need, not a second one.
            $same = CustomerRequirement::query()->where('customer_id', $booking->customer_id)->where('is_active', true)->with('localities')->get()
                ->filter(fn (CustomerRequirement $other) => $other->is($met) || $other->isSameNeedAs($met));

            foreach ($same as $requirement) {
                $requirement->update(['is_active' => false, 'fulfilled_by_booking_id' => $booking->id]);
                event(new RequirementChanged($requirement));
            }
        });
    }

    /** The booking was cancelled: the customer is looking again. */
    public function undo(Booking $booking): void
    {
        DB::transaction(function () use ($booking) {
            foreach (CustomerRequirement::query()->where('fulfilled_by_booking_id', $booking->id)->get() as $requirement) {
                $requirement->update(['is_active' => true, 'fulfilled_by_booking_id' => null]);
                event(new RequirementChanged($requirement));
            }
        });
    }
}
