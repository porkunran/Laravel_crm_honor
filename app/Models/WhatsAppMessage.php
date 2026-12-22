<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A WhatsApp message sent or received through the Cloud API.
 *
 * @property int $id
 * @property int|null $customer_id
 * @property int|null $lead_id
 * @property int|null $user_id
 * @property string $direction
 * @property string|null $external_id
 * @property string|null $body
 * @property string $status
 * @property string|null $problem
 * @property CarbonImmutable $created_at
 * @property-read Customer|null $customer
 * @property-read Lead|null $lead
 * @property-read User|null $user
 */
#[Fillable(['customer_id', 'lead_id', 'user_id', 'whatsapp_template_id', 'direction', 'external_id', 'body', 'status', 'problem'])]
class WhatsAppMessage extends Model
{
    use SoftDeletes;

    public const IN = 'in';

    public const OUT = 'out';

    protected $table = 'whatsapp_messages';

    protected function casts(): array
    {
        return [
            'created_at' => 'immutable_datetime',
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
