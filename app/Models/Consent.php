<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Where and when a customer agreed to be messaged on a channel.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $channel
 * @property string $source
 * @property CarbonImmutable $given_at
 * @property CarbonImmutable|null $withdrawn_at
 */
#[Fillable(['customer_id', 'channel', 'source', 'recorded_by', 'given_at', 'withdrawn_at'])]
class Consent extends Model
{
    use SoftDeletes;

    public const WHATSAPP = 'whatsapp';

    protected function casts(): array
    {
        return [
            'given_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
