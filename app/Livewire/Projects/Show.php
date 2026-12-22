<?php

namespace App\Livewire\Projects;

use App\Enums\MediaKind;
use App\Enums\PermissionName;
use App\Enums\UnitStatus;
use App\Livewire\Concerns\WithActor;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\Unit;
use App\Models\User;
use App\Queries\ProjectPage;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/** One project: what it offers, which units are free, who asked about it and who it would suit. */
#[On('project-updated')]
#[On('lead-updated')]
class Show extends Component
{
    use WithActor;

    public const TABS = ['overview' => 'Overview', 'units' => 'Units', 'enquiries' => 'Enquiries', 'matches' => 'Matches'];

    #[Locked]
    public int $projectId;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    // Units
    public string $tower = '';

    public string $status = '';

    public string $type = '';

    // Enquiries
    public string $show = 'open';

    public string $stage = '';

    public string $person = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        abort_if($project->is_draft && ! $this->actor()->can('update', $project), 404);
        $this->projectId = $project->id;
    }

    public function choose(string $show): void
    {
        $this->show = in_array($show, ['open', 'booked', 'lost'], true) ? $show : 'open';
        $this->stage = '';
    }

    public function chooseStage(int $stage): void
    {
        $this->stage = $this->stage === (string) $stage ? '' : (string) $stage;
        $this->show = $this->stage === '' ? 'open' : 'any';
    }

    public function render(ProjectPage $page): View
    {
        $viewer = $this->actor();
        $project = Project::with(['locality', 'media', 'towers', 'team', 'configurations' => fn ($query) => $query->with('propertyType')->withCount(['units', 'units as free_count' => fn ($query) => $query->where('status', UnitStatus::Available)])])->findOrFail($this->projectId);
        $this->authorize('view', $project);

        $tab = array_key_exists($this->tab, self::TABS) ? $this->tab : 'overview';
        $counts = $page->unitCounts($project);
        $isManager = $viewer->can(PermissionName::ViewTeam->value);

        return view('livewire.projects.show', [
            'project' => $project,
            'current' => $tab,
            'counts' => $counts,
            'total' => array_sum($counts),
            'enquiryCount' => Lead::query()->where('project_id', $project->id)->open()->visibleTo($viewer)->count(),
            'matchCount' => ProjectMatch::query()->where('project_id', $project->id)->visibleTo($viewer)->count(),
            'mayManage' => $viewer->can('update', $project),
            'isManager' => $isManager,
        ] + match ($tab) {
            'units' => $this->unitsTab($page, $project),
            'enquiries' => $this->enquiriesTab($page, $project, $viewer, $isManager),
            default => ['brochures' => $project->media->where('kind', MediaKind::Brochure)],
        })->title($project->name);
    }

    /** @return array<string, mixed> */
    private function unitsTab(ProjectPage $page, Project $project): array
    {
        // Units without a tower come first; otherwise the first tower is open.
        $loose = $project->units()->whereNull('tower_id')->exists();
        $towers = ($loose ? ['0' => 'No tower'] : []) + $project->towers->pluck('name', 'id')->all();
        $chosen = array_key_exists($this->tower, $towers) ? $this->tower : (string) array_key_first($towers);
        $status = UnitStatus::tryFrom($this->status)->value ?? '';

        return [
            'towers' => $towers,
            'chosen' => $chosen,
            'floors' => $page->units($project, (int) $chosen ?: null, $status, (int) $this->type ?: null)->groupBy(fn (Unit $unit) => $unit->floor),
        ];
    }

    /** @return array<string, mixed> */
    private function enquiriesTab(ProjectPage $page, Project $project, User $viewer, bool $isManager): array
    {
        $person = (int) $this->person ?: null;
        $leads = $page->enquiries($project, $viewer, $this->show, $person, (int) $this->stage ?: null);

        return [
            'stageCounts' => $page->stageCounts($project, $viewer, $person),
            'leadTotal' => (clone $leads)->count(),
            'leads' => $leads->limit(20)->get(),
            'people' => $isManager ? User::query()->visibleTo($viewer)->orderBy('name')->pluck('name', 'id')->all() : [],
        ];
    }
}
