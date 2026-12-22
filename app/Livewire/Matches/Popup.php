<?php

namespace App\Livewire\Matches;

use App\Actions\Matches\HideMatchPopup;
use App\Actions\Matches\SendMatchesToAll;
use App\Livewire\Concerns\WithMatches;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Queries\MatchInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Pops up on any screen when a project fits this person's customers. One project at a time. */
class Popup extends Component
{
    use WithMatches;

    private const TOP = 5;

    /** The project on show. It stays until the person closes it, also when its last match has been dealt with. */
    #[Locked]
    public ?int $projectId = null;

    public function sendToAll(MatchInbox $inbox, SendMatchesToAll $action, HideMatchPopup $hide): void
    {
        $matches = $this->best($inbox)->get();
        $this->tellResult($action->handle($matches, $this->actor()));
        $this->close($hide);
    }

    public function close(HideMatchPopup $hide): void
    {
        if ($this->projectId) {
            $hide->handle($this->actor(), $this->projectId);
            $this->projectId = null;
        }
    }

    public function later(HideMatchPopup $hide): void
    {
        if ($this->projectId) {
            $hide->handle($this->actor(), $this->projectId, untilTomorrow: true);
            $this->projectId = null;
            $this->notify('We will remind you tomorrow');
        }
    }

    public function render(MatchInbox $inbox): View
    {
        if ($this->projectId === null || $this->best($inbox)->doesntExist()) {
            $this->projectId = $inbox->unseen($this->actor())->orderByDesc('score')->value('project_id');
        }

        return view('livewire.matches.popup', [
            'project' => $this->projectId ? Project::withTrashed()->with('locality')->find($this->projectId) : null,
            'matches' => $this->projectId ? $this->best($inbox)->limit(self::TOP)->get() : collect(),
            'total' => $this->projectId ? $this->best($inbox)->count() : 0,
        ]);
    }

    /** @return Builder<ProjectMatch> */
    private function best(MatchInbox $inbox): Builder
    {
        return $inbox->unseen($this->actor())->where('project_id', $this->projectId)->bestPerCustomer()
            ->with(['customer.owner', 'requirement.localities', 'configuration.propertyType', 'configuration.project.locality', 'project'])->orderByDesc('score')->orderBy('id');
    }
}
