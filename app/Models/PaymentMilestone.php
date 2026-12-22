<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * One line of a booking's payment plan. What is paid comes from App\Domain\Bookings\BookingLedger.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $sort_order
 * @property string $title
 * @property int $amount
 * @property CarbonImmutable|null $due_on
 * @property CarbonImmutable|null $reminded_at
 * @property-read Booking $booking
 */
#[Fillable(['booking_id', 'sort_order', 'title', 'amount', 'due_on', 'reminded_at'])]
class PaymentMilestone extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['due_on' => 'immutable_date', 'reminded_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
