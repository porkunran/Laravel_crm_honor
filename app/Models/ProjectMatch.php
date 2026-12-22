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
use Illuminate\Support\Facades\DB;

/**
 * A customer's requirement that fits a unit type. RunMatching adds the rows and keeps the scores up to date.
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
 * @property CarbonImmutable|null $notified_at
 * @property CarbonImmutable|null $seen_at
 * @property CarbonImmutable|null $snoozed_until
 * @property CarbonImmutable|null $remind_at
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable $created_at
 * @property-read Customer $customer
 * @property-read CustomerRequirement $requirement
 * @property-read UnitConfiguration $configuration
 * @property-read Project $project
 * @property-read MasterDataOption|null $dismissReason
 */
#[Fillable(['requirement_id', 'customer_id', 'project_id', 'unit_configuration_id', 'score', 'criteria', 'status', 'contacted_at', 'contacted_by', 'dismiss_reason_id', 'converted_lead_id', 'notified_at', 'seen_at', 'snoozed_until', 'remind_at', 'reminded_at'])]
class ProjectMatch extends Model
{
    use SoftDeletes;

    protected $table = 'customer_project_matches';

    protected $attributes = ['status' => 'new'];

    protected function casts(): array
    {
        return ['criteria' => 'array', 'status' => MatchStatus::class, 'contacted_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'notified_at' => 'immutable_datetime', 'seen_at' => 'immutable_datetime', 'snoozed_until' => 'immutable_datetime', 'remind_at' => 'immutable_datetime', 'reminded_at' => 'immutable_datetime'];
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

    /** Details were sent and no reply came in time. */
    public function needsChecking(): bool
    {
        return $this->status === MatchStatus::Contacted && $this->remind_at?->isPast() === true;
    }

    /**
     * Every match of the same customer for the same project: other unit types, or the needs of an earlier lead. People deal with them as one.
     *
     * @return Builder<ProjectMatch>
     */
    public function together(): Builder
    {
        return self::query()->where('customer_id', $this->customer_id)->where('project_id', $this->project_id);
    }

    /**
     * One row per customer and project: the best score of those in the query.
     *
     * @param  Builder<ProjectMatch>  $query
     */
    #[Scope]
    protected function bestPerCustomer(Builder $query): void
    {
        $rows = $query->clone()->toBase()->selectRaw('customer_project_matches.id, row_number() over (partition by customer_project_matches.customer_id, customer_project_matches.project_id order by customer_project_matches.score desc, customer_project_matches.id) as place');
        $query->whereIn('customer_project_matches.id', DB::query()->fromSub($rows, 'ranked')->where('place', 1)->select('id'));
    }

    /**
     * New matches of people who may be told; the nightly run takes the others away.
     *
     * @param  Builder<ProjectMatch>  $query
     */
    #[Scope]
    protected function waiting(Builder $query): void
    {
        $query->where('status', MatchStatus::New)->whereHas('customer', fn (Builder $query) => $query->whereNull('do_not_contact_at'));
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
