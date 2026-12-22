<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A KYC or booking file. It lives on the private disk and is only reached through DocumentController.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $type_id
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property CarbonImmutable $created_at
 * @property-read Booking $booking
 * @property-read MasterDataOption $type
 * @property-read User $uploader
 */
#[Fillable(['booking_id', 'type_id', 'path', 'original_name', 'mime', 'size', 'uploaded_by'])]
class BookingDocument extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'type_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by')->withTrashed();
    }
}
