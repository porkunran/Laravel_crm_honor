<?php

namespace App\Models;

use App\Enums\UnitStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One flat, villa or plot. Its status changes only through App\Domain\Inventory\UnitTransition.
 *
 * @property int $id
 * @property int $project_id
 * @property int|null $tower_id
 * @property int $unit_configuration_id
 * @property string $number
 * @property int $floor
 * @property int $carpet_sqft
 * @property int $saleable_sqft
 * @property int|null $facing_id
 * @property UnitStatus $status
 * @property int|null $blocked_for_lead_id
 * @property int|null $blocked_by
 * @property CarbonImmutable|null $blocked_until
 * @property-read Project $project
 * @property-read Tower|null $tower
 * @property-read UnitConfiguration $configuration
 * @property-read MasterDataOption|null $facing
 * @property-read Lead|null $blockedLead
 * @property-read User|null $blocker
 * @property-read Booking|null $booking
 */
#[Fillable(['project_id', 'tower_id', 'unit_configuration_id', 'number', 'floor', 'carpet_sqft', 'saleable_sqft', 'facing_id', 'status', 'blocked_for_lead_id', 'blocked_by', 'blocked_until'])]
class Unit extends Model
{
    /** @use HasFactory<UnitFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $attributes = ['status' => 'available', 'floor' => 0];

    protected function casts(): array
    {
        return ['status' => UnitStatus::class, 'blocked_until' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Tower, $this> */
    public function tower(): BelongsTo
    {
        return $this->belongsTo(Tower::class)->withTrashed();
    }

    /** @return BelongsTo<UnitConfiguration, $this> */
    public function configuration(): BelongsTo
    {
        return $this->belongsTo(UnitConfiguration::class, 'unit_configuration_id')->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function facing(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'facing_id')->withTrashed();
    }

    /** @return BelongsTo<Lead, $this> */
    public function blockedLead(): BelongsTo
    {
        return $this->belongsTo(Lead::class, 'blocked_for_lead_id');
    }

    /** @return BelongsTo<User, $this> */
    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_by')->withTrashed();
    }

    /** @return HasOne<Booking, $this> the booking that holds the unit now */
    public function booking(): HasOne
    {
        return $this->hasOne(Booking::class)->whereNull('cancelled_at');
    }

    /** @return HasMany<Booking, $this> */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Before GST, registration and other charges. */
    public function price(): int
    {
        return (int) round($this->saleable_sqft * (float) $this->configuration->rate_per_saleable_sqft);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('units')->logOnly(['number', 'floor', 'carpet_sqft', 'saleable_sqft', 'status'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
