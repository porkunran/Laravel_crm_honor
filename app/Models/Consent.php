<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Where and when a customer shared their details with us, or agreed to be messaged on a channel.
 *
 * @property int $id
 * @property int $customer_id
 * @property string $channel
 * @property string $source
 * @property CarbonImmutable $given_at
 * @property CarbonImmutable|null $withdrawn_at
 * @property-read User|null $recorder
 */
#[Fillable(['customer_id', 'channel', 'source', 'recorded_by', 'given_at', 'withdrawn_at'])]
class Consent extends Model
{
    use SoftDeletes;

    /** They enquired, so we may contact them about it. Every customer has this one. */
    public const ENQUIRY = 'enquiry';

    public const WHATSAPP = 'whatsapp';

    protected function casts(): array
    {
        return [
            'given_at' => 'immutable_datetime',
            'withdrawn_at' => 'immutable_datetime',
        ];
    }

    public function label(): string
    {
        return $this->channel === self::WHATSAPP ? 'WhatsApp messages' : 'Contact about their enquiry';
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }
}
