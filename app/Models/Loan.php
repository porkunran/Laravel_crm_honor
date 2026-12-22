<?php

namespace App\Models;

use App\Enums\LoanStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $booking_id
 * @property string $bank
 * @property int $amount
 * @property LoanStatus $status
 * @property CarbonImmutable|null $applied_on
 * @property CarbonImmutable|null $sanctioned_on
 * @property CarbonImmutable|null $disbursed_on
 * @property-read Booking $booking
 */
#[Fillable(['booking_id', 'bank', 'amount', 'status', 'applied_on', 'sanctioned_on', 'disbursed_on', 'pending_alerted_at'])]
class Loan extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['status' => LoanStatus::class, 'applied_on' => 'immutable_date', 'sanctioned_on' => 'immutable_date', 'disbursed_on' => 'immutable_date', 'pending_alerted_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
