<?php

namespace App\Models;

use App\Enums\CommissionType;
use App\Enums\ProjectStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $name
 * @property int|null $locality_id
 * @property ProjectStatus $status
 * @property string|null $address
 * @property bool $is_draft
 * @property CarbonImmutable|null $possession_on
 * @property string|null $rera_number
 * @property CommissionType|null $commission_type
 * @property string|null $commission_value
 * @property list<array{title: string, percent: float|int, days: int|null}>|null $payment_plan
 * @property-read Locality|null $locality
 */
#[Fillable(['name', 'locality_id', 'address', 'status', 'is_draft', 'possession_on', 'rera_number', 'commission_type', 'commission_value', 'payment_plan'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected $attributes = ['is_draft' => false];

    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'is_draft' => 'boolean',
            'possession_on' => 'immutable_date',
            'commission_type' => CommissionType::class,
            'commission_value' => 'decimal:2',
            'payment_plan' => 'array',
        ];
    }

    /** @return BelongsTo<Locality, $this> */
    public function locality(): BelongsTo
    {
        return $this->belongsTo(Locality::class);
    }

    /**
     * Executives who get this project's new enquiries first.
     *
     * @return BelongsToMany<User, $this>
     */
    public function team(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** @return HasMany<Lead, $this> */
    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** @return HasMany<ProjectAlias, $this> */
    public function aliases(): HasMany
    {
        return $this->hasMany(ProjectAlias::class)->orderBy('alias');
    }

    /** @return HasMany<Tower, $this> */
    public function towers(): HasMany
    {
        return $this->hasMany(Tower::class)->orderBy('name');
    }

    /** @return HasMany<UnitConfiguration, $this> */
    public function configurations(): HasMany
    {
        return $this->hasMany(UnitConfiguration::class)->orderBy('bhk')->orderBy('id');
    }

    /** @return HasMany<Unit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /** @return HasMany<ProjectMedia, $this> */
    public function media(): HasMany
    {
        return $this->hasMany(ProjectMedia::class)->orderBy('id');
    }

    /** @return HasMany<ProjectMatch, $this> */
    public function matches(): HasMany
    {
        return $this->hasMany(ProjectMatch::class);
    }

    /** @return HasMany<PriceList, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PriceList::class);
    }

    /**
     * Projects a new lead can be added to.
     *
     * @param  Builder<Project>  $query
     */
    #[Scope]
    protected function takingEnquiries(Builder $query): void
    {
        $query->where('is_draft', false)->whereIn('status', [ProjectStatus::PreLaunch, ProjectStatus::Selling]);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('projects')->logOnly(['name', 'locality.name', 'status', 'possession_on', 'rera_number', 'commission_type', 'commission_value'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
