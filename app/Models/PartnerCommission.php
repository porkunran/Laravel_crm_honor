<?php

namespace App\Models;

use App\Enums\CommissionStatus;
use App\Enums\CommissionType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * What we owe a broker for one booking.
 *
 * @property int $id
 * @property int $booking_id
 * @property int $channel_partner_id
 * @property int $project_id
 * @property CommissionType|null $commission_type
 * @property string|null $commission_value
 * @property int $amount
 * @property CommissionStatus $status
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $paid_on
 * @property string|null $payment_reference
 * @property CarbonImmutable|null $reversed_at
 * @property-read Booking $booking
 * @property-read ChannelPartner $partner
 * @property-read Project $project
 */
#[Fillable(['booking_id', 'channel_partner_id', 'project_id', 'commission_type', 'commission_value', 'amount', 'status', 'approved_by', 'approved_at', 'paid_on', 'payment_reference', 'reversed_at'])]
class PartnerCommission extends Model
{
    use LogsActivity, SoftDeletes;

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['commission_type' => CommissionType::class, 'commission_value' => 'decimal:2', 'status' => CommissionStatus::class, 'approved_at' => 'immutable_datetime', 'paid_on' => 'immutable_date', 'reversed_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Booking, $this> */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** @return BelongsTo<ChannelPartner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(ChannelPartner::class, 'channel_partner_id')->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('partners')->logOnly(['amount', 'status', 'paid_on', 'payment_reference'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
