<?php

namespace App\Queries;

use App\Enums\MatchStatus;
use App\Enums\SystemStage;
use App\Enums\UnitStatus;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** The numbers and lists on a project's page. People count only the enquiries and matches they may see. */
final class ProjectPage
{
    /** Days a match may wait before it counts as late. */
    public const MATCH_WAIT_DAYS = 2;

    /** @return array<string, int> units per status, with every status present */
    public function unitCounts(Project $project): array
    {
        $found = $project->units()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn (mixed $total) => (int) $total)->all();

        return $found + array_fill_keys(array_column(UnitStatus::cases(), 'value'), 0);
    }

    /** @return Collection<int, Unit> one tower, top floor first */
    public function units(Project $project, ?int $towerId, string $status = '', ?int $typeId = null): Collection
    {
        return $project->units()->where('tower_id', $towerId)
            ->when($status !== '', fn (Builder $query) => $query->where('status', $status))
            ->when($typeId, fn (Builder $query, int $id) => $query->where('unit_configuration_id', $id))
            ->with('configuration.propertyType')->orderByDesc('floor')->orderBy('number')->get();
    }

    /** @return array<int, int> leads per stage id */
    public function stageCounts(Project $project, User $viewer, ?int $ownerId = null): array
    {
        return $this->leads($project, $viewer, $ownerId)->toBase()->selectRaw('stage_id, count(*) as total')->groupBy('stage_id')->pluck('total', 'stage_id')->map(fn (mixed $total) => (int) $total)->all();
    }

    /**
     * @param  'open'|'booked'|'lost'  $show
     * @return Builder<Lead>
     */
    public function enquiries(Project $project, User $viewer, string $show, ?int $ownerId = null, ?int $stageId = null): Builder
    {
        return $this->leads($project, $viewer, $ownerId)
            ->when($show === 'open', fn (Builder $query) => $query->open())
            ->when($show === 'booked', fn (Builder $query) => $query->whereRelation('stage', 'system_meaning', SystemStage::Won))
            ->when($show === 'lost', fn (Builder $query) => $query->whereRelation('stage', 'system_meaning', SystemStage::Lost))
            ->when($stageId, fn (Builder $query, int $id) => $query->where('stage_id', $id))
            ->with(['customer', 'project', 'requirement.localities', 'stage', 'callStatus', 'source', 'partnerClaims', 'owner', 'nextFollowUp', 'lostReason', 'disqualifyReason'])
            ->latest('id');
    }

    /** @return array{matched: int, contacted: int, converted: int, booked: int, waiting: int, late: int} */
    public function matchFunnel(Project $project, User $viewer): array
    {
        $matches = fn (): Builder => ProjectMatch::query()->where('project_id', $project->id)->visibleTo($viewer);

        return [
            'matched' => $matches()->count(),
            'contacted' => $matches()->where(fn (Builder $query) => $query->whereNotNull('contacted_at')->orWhere('status', MatchStatus::Converted))->count(),
            'converted' => $matches()->where('status', MatchStatus::Converted)->count(),
            'booked' => $matches()->whereIn('converted_lead_id', Lead::query()->whereHas('booking', fn (Builder $query) => $query->whereNull('cancelled_at'))->select('id'))->count(),
            'waiting' => $matches()->where('status', MatchStatus::New)->count(),
            'late' => $matches()->where('status', MatchStatus::New)->where('created_at', '<', now()->subDays(self::MATCH_WAIT_DAYS))->count(),
        ];
    }

    /** @return Builder<ProjectMatch> best score first */
    public function matches(Project $project, User $viewer, MatchStatus $status): Builder
    {
        return ProjectMatch::query()->where('project_id', $project->id)->visibleTo($viewer)->where('status', $status)
            ->with(['customer.owner', 'customer.leads' => fn ($query) => $query->with(['project', 'stage', 'lostReason', 'disqualifyReason'])->latest('id'), 'requirement.localities', 'configuration.propertyType', 'dismissReason'])
            ->orderByDesc('score')->orderBy('id');
    }

    /** @return Builder<Lead> */
    private function leads(Project $project, User $viewer, ?int $ownerId): Builder
    {
        return Lead::query()->where('project_id', $project->id)->visibleTo($viewer)->when($ownerId, fn (Builder $query, int $id) => $query->where('owner_id', $id));
    }
}
