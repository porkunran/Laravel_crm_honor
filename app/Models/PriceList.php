<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One rate a unit type has had. Rows are only ever added.
 *
 * @property int $id
 * @property int $project_id
 * @property int $unit_configuration_id
 * @property string $rate_per_saleable_sqft
 * @property string|null $previous_rate
 * @property CarbonImmutable $created_at
 * @property-read UnitConfiguration $configuration
 * @property-read User|null $changedBy
 */
#[Fillable(['project_id', 'unit_configuration_id', 'rate_per_saleable_sqft', 'previous_rate', 'changed_by'])]
class PriceList extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['rate_per_saleable_sqft' => 'decimal:2', 'previous_rate' => 'decimal:2', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<UnitConfiguration, $this> */
    public function configuration(): BelongsTo
    {
        return $this->belongsTo(UnitConfiguration::class, 'unit_configuration_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by')->withTrashed();
    }
}
