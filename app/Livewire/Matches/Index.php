<?php

namespace App\Livewire\Matches;

use App\Actions\Matches\HideMatchPopup;
use App\Actions\Matches\SendMatchesToAll;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithMatches;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Queries\MatchInbox;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Every match this person may work on, over all projects. */
#[On('match-updated')]
#[Title('Matches')]
class Index extends Component
{
    use WithMatches, WithPagination;

    #[Url(except: 'new')]
    public string $show = 'new';

    #[Url(except: '')]
    public string $project = '';

    #[Url(except: '')]
    public string $person = '';

    /** Seeing the list counts as having seen the pop-up. */
    public function mount(MatchInbox $inbox, HideMatchPopup $hide): void
    {
        $this->authorize('viewAny', ProjectMatch::class);

        foreach ($inbox->unseen($this->actor())->distinct()->pluck('project_id') as $projectId) {
            $hide->handle($this->actor(), (int) $projectId);
        }
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function choose(string $show): void
    {
        $this->show = $show;
        $this->resetPage();
    }

    public function sendToAll(MatchInbox $inbox, SendMatchesToAll $action): void
    {
        abort_unless((int) $this->project > 0, 404);

        $matches = $inbox->get($this->actor(), 'new', (int) $this->project, (int) $this->person ?: null)->get()->filter(fn (ProjectMatch $match) => $this->actor()->can('update', $match));
        $this->tellResult($action->handle($matches, $this->actor()));
    }

    public function render(MatchInbox $inbox): View
    {
        $viewer = $this->actor();
        $show = isset(MatchInbox::SHOW[$this->show]) ? $this->show : 'new';
        $project = (int) $this->project ?: null;
        $person = (int) $this->person ?: null;

        return view('livewire.matches.index', [
            'current' => $show,
            'counts' => $inbox->counts($viewer, $project, $person),
            'matches' => $inbox->get($viewer, $show, $project, $person)->paginate(20),
            'projects' => Project::query()->whereIn('id', ProjectMatch::query()->visibleTo($viewer)->select('project_id'))->orderBy('name')->pluck('name', 'id')->all(),
            'people' => $viewer->can(PermissionName::ViewTeam->value) ? User::query()->visibleTo($viewer)->orderBy('name')->pluck('name', 'id')->all() : [],
            'reasons' => $this->dismissReasons(),
        ]);
    }
}
