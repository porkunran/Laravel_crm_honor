<?php

namespace App\Models;

use App\Enums\ActivityType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One line of a customer's timeline.
 *
 * @property int $id
 * @property int $customer_id
 * @property int|null $lead_id
 * @property int|null $user_id
 * @property ActivityType $type
 * @property string $title
 * @property string|null $chip
 * @property string|null $body
 * @property array<string, mixed>|null $meta
 * @property CarbonImmutable $occurred_at
 * @property-read Lead|null $lead
 * @property-read User|null $user
 */
#[Fillable(['customer_id', 'lead_id', 'user_id', 'type', 'title', 'chip', 'body', 'meta', 'occurred_at'])]
class Activity extends Model
{
    public $timestamps = false;

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('The timeline can only be added to.'));
        static::deleting(fn () => throw new LogicException('The timeline can only be added to.'));
    }

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'meta' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
