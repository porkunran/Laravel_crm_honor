<?php

namespace App\Livewire\Projects;

use App\Actions\Projects\SaveProject;
use App\Enums\LocalityType;
use App\Enums\ProjectStatus;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Locality;
use App\Models\Project;
use App\Models\User;
use App\Rules\ProjectRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Project names, locations and teams, so leads can point at them. Units and prices come with Milestone 3. */
#[Title('Projects')]
class Index extends Component
{
    use WithFormFeedback;

    public const LABELS = ['name' => 'Project name', 'locality_id' => 'Location', 'status' => 'Status', 'team_ids' => 'Project team'];

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public ?int $locality_id = null;

    public string $status = 'selling';

    /** @var list<int|string> */
    public array $team_ids = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Project::class);
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, self::LABELS)) {
            $this->validateOnly($property, ProjectRules::rules($this->editing()), ProjectRules::messages());
        }
    }

    public function create(): void
    {
        $this->authorize('create', Project::class);

        $this->reset('editingId', 'name', 'locality_id', 'status', 'team_ids');
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $project = Project::findOrFail($id);
        $this->authorize('update', $project);

        $this->editingId = $project->id;
        $this->name = $project->name;
        $this->locality_id = $project->locality_id;
        $this->status = $project->status->value;
        $this->team_ids = array_values(array_map(strval(...), $project->team->modelKeys()));
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function save(SaveProject $action): void
    {
        $project = $this->editing();
        $project ? $this->authorize('update', $project) : $this->authorize('create', Project::class);

        $this->submit(fn () => $action->handle($project, $this->validate(ProjectRules::rules($project), ProjectRules::messages())));

        $this->formOpen = false;
        $this->notify('Project saved');
    }

    public function render(): View
    {
        return view('livewire.projects.index', [
            'projects' => Project::query()->with(['locality', 'team'])->withCount(['leads as open_leads_count' => fn ($query) => $query->open()])->orderBy('name')->get(),
            'localities' => $this->formOpen ? Locality::query()->where('type', LocalityType::Locality)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'people' => $this->formOpen ? User::query()->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all() : [],
            'statuses' => ProjectStatus::choices(),
        ]);
    }

    private function editing(): ?Project
    {
        return $this->editingId ? Project::findOrFail($this->editingId) : null;
    }
}
