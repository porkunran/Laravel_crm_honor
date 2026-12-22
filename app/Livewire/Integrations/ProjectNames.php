<?php

namespace App\Livewire\Integrations;

use App\Actions\Integrations\SaveProjectAlias;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Project;
use App\Models\ProjectAlias;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Component;

/** Other names portals and forms use for our projects. */
class ProjectNames extends Component
{
    use WithFormFeedback;

    public string $alias = '';

    public ?int $project_id = null;

    public function mount(): void
    {
        $this->authorize('viewAny', ProjectAlias::class);
    }

    public function add(SaveProjectAlias $action): void
    {
        $this->authorize('create', ProjectAlias::class);

        $this->submit(function () use ($action) {
            $this->validate(['alias' => ['required', 'string', 'max:150'], 'project_id' => ['required', Rule::exists('projects', 'id')->whereNull('deleted_at')]],
                ['alias.*' => 'Enter the name they use, up to 150 characters', 'project_id.*' => 'Choose the project']);
            $action->handle(Project::findOrFail($this->project_id), $this->alias);
        });

        $this->reset('alias', 'project_id');
        $this->notify('Name added');
    }

    public function remove(int $id, SaveProjectAlias $action): void
    {
        $alias = ProjectAlias::findOrFail($id);
        $this->authorize('delete', $alias);
        $action->remove($alias);
        $this->notify('Name removed');
    }

    public function render(): View
    {
        return view('livewire.integrations.project-names', [
            'aliases' => ProjectAlias::query()->with('project')->orderBy('alias')->get(),
            'projects' => Project::query()->orderBy('name')->pluck('name', 'id')->all(),
        ]);
    }
}
