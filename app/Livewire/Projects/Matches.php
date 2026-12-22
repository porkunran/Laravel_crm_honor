<?php

namespace App\Livewire\Projects;

use App\Actions\Matches\SendMatchesToAll;
use App\Livewire\Concerns\WithMatches;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Queries\MatchInbox;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/** Earlier customers whose needs fit this project, best fit first. */
#[On('match-updated')]
class Matches extends Component
{
    use WithMatches, WithPagination;

    #[Locked]
    public int $projectId;

    public string $status = 'new';

    public function mount(int $projectId): void
    {
        $this->projectId = $projectId;
        $this->authorize('view', $this->project());
    }

    public function choose(string $status): void
    {
        $this->status = isset(MatchInbox::SHOW[$status]) ? $status : 'new';
        $this->resetPage();
    }

    public function sendToAll(MatchInbox $inbox, SendMatchesToAll $action): void
    {
        $matches = $inbox->get($this->actor(), 'new', $this->projectId)->get()->filter(fn (ProjectMatch $match) => $this->actor()->can('update', $match));
        $this->tellResult($action->handle($matches, $this->actor()));
    }

    public function render(MatchInbox $inbox): View
    {
        $project = $this->project();
        $this->authorize('view', $project);

        return view('livewire.projects.matches', [
            'funnel' => $inbox->funnel($this->actor(), $project->id),
            'counts' => $inbox->counts($this->actor(), $project->id),
            'matches' => $inbox->get($this->actor(), $this->status, $project->id)->paginate(20),
            'reasons' => $this->dismissReasons(),
        ]);
    }

    private function project(): Project
    {
        return Project::findOrFail($this->projectId);
    }
}
