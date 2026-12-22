<?php

namespace App\Models;

use App\Enums\MatchStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A customer's requirement that fits a unit type. The matching engine (Milestone 5) adds the rows.
 *
 * @property int $id
 * @property int $requirement_id
 * @property int $customer_id
 * @property int $project_id
 * @property int $unit_configuration_id
 * @property int $score
 * @property array<string, string> $criteria criterion => yes, partly, no or unknown
 * @property MatchStatus $status
 * @property CarbonImmutable|null $contacted_at
 * @property int|null $converted_lead_id
 * @property CarbonImmutable $created_at
 * @property-read Customer $customer
 * @property-read CustomerRequirement $requirement
 * @property-read UnitConfiguration $configuration
 * @property-read Project $project
 * @property-read MasterDataOption|null $dismissReason
 */
#[Fillable(['requirement_id', 'customer_id', 'project_id', 'unit_configuration_id', 'score', 'criteria', 'status', 'contacted_at', 'contacted_by', 'dismiss_reason_id', 'converted_lead_id'])]
class ProjectMatch extends Model
{
    use SoftDeletes;

    protected $table = 'customer_project_matches';

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return ['criteria' => 'array', 'status' => MatchStatus::class, 'contacted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<CustomerRequirement, $this> */
    public function requirement(): BelongsTo
    {
        return $this->belongsTo(CustomerRequirement::class, 'requirement_id');
    }

    /** @return BelongsTo<UnitConfiguration, $this> */
    public function configuration(): BelongsTo
    {
        return $this->belongsTo(UnitConfiguration::class, 'unit_configuration_id')->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<MasterDataOption, $this> */
    public function dismissReason(): BelongsTo
    {
        return $this->belongsTo(MasterDataOption::class, 'dismiss_reason_id')->withTrashed();
    }

    /**
     * Matches of customers this person may read.
     *
     * @param  Builder<ProjectMatch>  $query
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $viewer): void
    {
        $query->whereIn('customer_id', Customer::query()->visibleTo($viewer)->select('id'));
    }
}
