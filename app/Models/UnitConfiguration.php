<?php

namespace App\Models;

use App\Domain\Support\Money;
use Database\Factories\UnitConfigurationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A unit type of a project: "2 BHK, 1,050–1,180 sq ft at ₹4,400". Matching reads these.
 *
 * @property int $id
 * @property int $project_id
 * @property int $bhk
 * @property int $property_type_id
 * @property int|null $facing_id
 * @property int $carpet_min_sqft
 * @property int $carpet_max_sqft
 * @property int $saleable_min_sqft
 * @property int $saleable_max_sqft
 * @property string $rate_per_saleable_sqft
 * @property int $price_min
 * @property int $price_max
 * @property int|null $planned_units
 * @property int|null $units_count
 * @property int|null $free_count
 * @property-read Project $project
 * @property-read MasterDataOption $propertyType
 * @property-read MasterDataOption|null $facing
 */
#[Fillable(['project_id', 'bhk', 'property_type_id', 'facing_id', 'carpet_min_sqft', 'carpet_max_sqft', 'saleable_min_sqft', 'saleable_max_sqft', 'rate_per_saleable_sqft', 'price_min', 'price_max', 'planned_units'])]
class UnitConfiguration extends Model
{
    /** @use HasFactory<UnitConfigurationFactory> */
    use HasFactory, LogsActivity, SoftDeletes;

    protected function casts(): array
    {
        return ['rate_per_saleable_sqft' => 'decimal:2'];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'property_type_id')->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function facing(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'facing_id')->withTrashed();
    }

    /** @return HasMany<Unit, $this> */
    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    /** @return HasMany<PriceList, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(PriceList::class);
    }

    /** "2 BHK", or "3 BHK Villa" for anything but an apartment. */
    public function name(): string
    {
        return ($this->bhk >= 4 ? '4+' : $this->bhk).' BHK'.($this->propertyType->system_key === 'property_type.apartment' ? '' : ' '.$this->propertyType->label);
    }

    public function sizeLabel(): string
    {
        return self::range($this->saleable_min_sqft, $this->saleable_max_sqft).' sq ft';
    }

    public function carpetLabel(): string
    {
        return self::range($this->carpet_min_sqft, $this->carpet_max_sqft).' sq ft';
    }

    public function priceLabel(): string
    {
        return $this->price_min === $this->price_max ? Money::short($this->price_min) : Money::short($this->price_min).' – '.Money::short($this->price_max);
    }

    /** The same price spread over the carpet area only. */
    public function carpetRate(): int
    {
        return (int) round((float) $this->rate_per_saleable_sqft * $this->saleable_min_sqft / $this->carpet_min_sqft);
    }

    private static function range(int $from, int $to): string
    {
        return $from === $to ? number_format($from) : number_format($from).'–'.number_format($to);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('projects')->logOnly(['bhk', 'carpet_min_sqft', 'carpet_max_sqft', 'saleable_min_sqft', 'saleable_max_sqft', 'rate_per_saleable_sqft', 'planned_units'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
