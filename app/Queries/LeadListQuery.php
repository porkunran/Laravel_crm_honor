<?php

namespace App\Queries;

use App\Domain\Support\Settings;
use App\Enums\CustomFieldEntity;
use App\Enums\FollowUpStatus;
use App\Enums\StagePhase;
use App\Enums\SystemStage;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** The Leads list: what a person may see, narrowed by chip, search and filters. */
final class LeadListQuery
{
    public const CHIPS = [
        'all' => 'All open', 'new' => 'New', 'overdue' => 'Overdue', 'telecalling' => 'Telecalling', 'sales' => 'Sales',
        'late' => 'Not contacted in time', 'stale' => 'Stale', 'unassigned' => 'No owner', 'closed' => 'Closed',
    ];

    public const FILTERS = ['stage', 'status', 'project', 'source', 'owner', 'priority'];

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  array<string, string>  $filters  by FILTERS, or by the form name of a custom field
     * @return Builder<Lead>
     */
    public function get(User $viewer, string $chip = 'all', string $search = '', array $filters = []): Builder
    {
        $query = $this->filtered($viewer, $search, $filters);
        $this->applyChip($query, $chip);

        return $query
            ->with(['customer', 'project', 'requirement.localities', 'stage', 'callStatus', 'source', 'partnerClaims', 'owner', 'nextFollowUp', 'lostReason', 'disqualifyReason'])
            ->when($chip === 'closed',
                fn (Builder $query) => $query->orderByDesc('leads.closed_at'),
                // Earliest next action first, so the most urgent work is on top.
                fn (Builder $query) => $query->orderBy(FollowUp::query()->select('due_at')->whereColumn('lead_id', 'leads.id')->where('status', FollowUpStatus::Open)))
            ->orderByDesc('leads.id');
    }

    /**
     * How many leads each chip would show with the same search and filters.
     *
     * @param  array<string, string>  $filters
     * @return array<string, int>
     */
    public function counts(User $viewer, string $search = '', array $filters = []): array
    {
        return collect(self::CHIPS)->map(function (string $label, string $chip) use ($viewer, $search, $filters) {
            $query = $this->filtered($viewer, $search, $filters);
            $this->applyChip($query, $chip);

            return $query->count();
        })->all();
    }

    /** @return array<string, int> leads that came in after this one, by source; not the ones this person added */
    public function arrivedSince(User $viewer, int $leadId): array
    {
        return Lead::query()->visibleTo($viewer)->open()->where('leads.id', '>', $leadId)->where(fn (Builder $query) => $query->whereNull('leads.created_by')->orWhere('leads.created_by', '!=', $viewer->id))
            ->join('lead_sources', 'lead_sources.id', '=', 'leads.source_id')->toBase()->groupBy('lead_sources.name')->orderByRaw('count(*) desc')
            ->selectRaw('lead_sources.name, count(*) as total')->pluck('total', 'name')->map(fn (mixed $total) => (int) $total)->all();
    }

    /** @param  Builder<Lead>  $query */
    public static function search(Builder $query, string $search): void
    {
        $search = trim($search);

        if (preg_match('/^L-?0*(\d+)$/i', $search, $parts) === 1) {
            $query->where('leads.id', (int) $parts[1]);

            return;
        }

        $query->whereHas('customer', fn (Builder $query) => CustomerSearch::apply($query, $search));
    }

    /**
     * @param  array<string, string>  $filters
     * @return Builder<Lead>
     */
    private function filtered(User $viewer, string $search, array $filters): Builder
    {
        $filters = array_filter($filters, fn (string $value) => $value !== '');

        return Lead::query()->visibleTo($viewer)
            ->when(trim($search) !== '', fn (Builder $query) => self::search($query, $search))
            ->when($filters['stage'] ?? null, fn (Builder $query, string $id) => $query->where('leads.stage_id', $id))
            ->when($filters['status'] ?? null, fn (Builder $query, string $id) => $query->where('leads.call_status_id', $id))
            ->when($filters['project'] ?? null, fn (Builder $query, string $id) => $id === 'any' ? $query->whereNull('leads.project_id') : $query->where('leads.project_id', $id))
            ->when($filters['source'] ?? null, fn (Builder $query, string $id) => $query->where('leads.source_id', $id))
            ->when($filters['owner'] ?? null, fn (Builder $query, string $id) => $query->where('leads.owner_id', $id))
            ->when($filters['priority'] ?? null, fn (Builder $query) => $query->where('leads.is_high_priority', true))
            ->tap(fn (Builder $query) => CustomFieldFilter::apply($query, CustomFieldEntity::Lead, $filters));
    }

    /** @param  Builder<Lead>  $query */
    private function applyChip(Builder $query, string $chip): void
    {
        if ($chip === 'closed') {
            $query->whereNotNull('leads.closed_at');

            return;
        }

        $query->open();

        match ($chip) {
            'new' => $query->withMeaning(SystemStage::New),
            'overdue' => $query->whereHas('nextFollowUp', fn (Builder $query) => $query->where('due_at', '<', now())),
            'telecalling' => $this->phase($query, StagePhase::Telecalling),
            'sales' => $this->phase($query, StagePhase::Sales),
            'late' => $query->notContactedInTime(),
            'stale' => $query->stale($this->settings->integer('leads.stale_days')),
            'unassigned' => $query->whereNull('leads.owner_id'),
            default => null,
        };
    }

    /** @param  Builder<Lead>  $query */
    private function phase(Builder $query, StagePhase $phase): void
    {
        $query->whereIn('leads.stage_id', MasterDataOption::withTrashed()->where('phase', $phase)->select('id'));
    }
}
