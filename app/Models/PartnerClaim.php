<?php

namespace App\Models;

use App\Enums\ClaimStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A broker saying they brought this customer, and what came of it.
 *
 * @property int $id
 * @property int $lead_id
 * @property int $customer_id
 * @property int $channel_partner_id
 * @property ClaimStatus $status
 * @property string|null $reason
 * @property CarbonImmutable $created_at
 * @property-read Lead $lead
 * @property-read ChannelPartner $partner
 */
#[Fillable(['lead_id', 'customer_id', 'channel_partner_id', 'status', 'reason', 'created_by', 'decided_by', 'decided_at'])]
class PartnerClaim extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return ['status' => ClaimStatus::class, 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<ChannelPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(ChannelPartner::class, 'channel_partner_id')->withTrashed();
    }

    /** What came of the claim, in words for the person who made it. */
    public function result(): string
    {
        return match ($this->status) {
            ClaimStatus::Accepted => "{$this->partner->name} has credit until this lead closes",
            ClaimStatus::Pending => 'We already had this customer, so a manager will decide on the broker',
            ClaimStatus::Refused => "Broker refused: {$this->reason}",
        };
    }
}
