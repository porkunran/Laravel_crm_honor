<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property int $lead_id
 * @property int $customer_id
 * @property int $project_id
 * @property int $booked_by
 * @property string $unit_label
 * @property int $agreement_value
 * @property int $booking_amount
 * @property CarbonImmutable $booked_on
 * @property-read Lead $lead
 * @property-read Project $project
 */
#[Fillable(['lead_id', 'customer_id', 'project_id', 'booked_by', 'unit_label', 'agreement_value', 'booking_amount', 'booked_on'])]
class Booking extends Model
{
    use LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return [
            'booked_on' => 'immutable_date',
        ];
    }

    /** @return BelongsTo<Lead, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('bookings')->logOnly(['unit_label', 'agreement_value', 'booking_amount', 'booked_on'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
