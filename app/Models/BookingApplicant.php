<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $booking_id
 * @property bool $is_primary
 * @property string $name
 * @property string|null $relation
 * @property string|null $phone
 * @property string|null $email
 * @property-read Booking $booking
 */
#[Fillable(['booking_id', 'is_primary', 'name', 'relation', 'phone', 'email'])]
class BookingApplicant extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
