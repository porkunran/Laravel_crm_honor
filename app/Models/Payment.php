<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money received. A wrong entry is voided with a reason (soft-deleted), never edited.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $amount
 * @property CarbonImmutable $paid_on
 * @property int|null $mode_id
 * @property string|null $reference
 * @property string|null $void_reason
 * @property-read Booking $booking
 * @property-read MasterDataOption|null $mode
 * @property-read User $recorder
 */
#[Fillable(['booking_id', 'amount', 'paid_on', 'mode_id', 'reference', 'recorded_by', 'void_reason', 'voided_by'])]
class Payment extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['paid_on' => 'immutable_date'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function mode(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'mode_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
