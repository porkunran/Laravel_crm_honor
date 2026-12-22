<?php

namespace App\Livewire\Projects;

use App\Actions\Matches\UpdateMatch;
use App\Domain\Support\MasterData;
use App\Enums\MatchStatus;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Queries\ProjectPage;
use App\Rules\MasterDataOptionRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

/** Earlier customers whose needs fit this project, best fit first. */
class Matches extends Component
{
    use WithActor, WithFormFeedback, WithPagination;

    public const CRITERIA = ['location' => 'Location', 'budget' => 'Budget', 'bhk' => 'Bedrooms', 'rate' => 'Rate', 'area' => 'Area', 'possession' => 'Possession'];

    #[Locked]
    public int $projectId;

    public string $status = 'new';

    /** The match being dismissed. */
    #[Locked]
    public ?int $dismissing = null;

    public bool $open = false;

    public string $reason_id = '';

    public function mount(int $projectId): void
    {
        $this->projectId = $projectId;
        $this->authorize('view', $this->project());
    }

    public function choose(string $status): void
    {
        $this->status = MatchStatus::tryFrom($status)->value ?? 'new';
        $this->resetPage();
    }

    public function contacted(int $id, UpdateMatch $action): void
    {
        $match = $this->match($id);
        $this->attempt(fn () => $action->contacted($match, $this->actor()), 'Marked as contacted');
    }

    public function convert(int $id, UpdateMatch $action): void
    {
        $match = $this->match($id);

        try {
            $lead = $action->convert($match, $this->actor());
        } catch (ValidationException $exception) {
            $this->notify($exception->getMessage(), 'warning');

            return;
        }

        session()->flash('snackbar', "New lead {$lead->code} created for {$match->customer->name}");
        $this->redirectRoute($this->actor()->can('view', Lead::findOrFail($lead->id)) ? 'leads.show' : 'leads.index', $lead);
    }

    public function askReason(int $id): void
    {
        $this->dismissing = $this->match($id)->id;
        $this->reset('reason_id');
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function save(UpdateMatch $action): void
    {
        $match = $this->match((int) $this->dismissing);

        $this->submit(function () use ($match, $action) {
            $this->validate(['reason_id' => ['required', 'integer', MasterDataOptionRules::choice('dismiss_reason')]], ['reason_id.*' => 'Choose a reason']);
            $action->dismiss($match, MasterDataOption::findOrFail((int) $this->reason_id), $this->actor());
        });

        $this->open = false;
        $this->notify('Match dismissed');
    }

    public function render(ProjectPage $page, MasterData $masterData): View
    {
        $project = $this->project();
        $this->authorize('view', $project);

        return view('livewire.projects.matches', [
            'funnel' => $page->matchFunnel($project, $this->actor()),
            'matches' => $page->matches($project, $this->actor(), MatchStatus::from($this->status))->paginate(20),
            'reasons' => $masterData->labels('dismiss_reason'),
        ]);
    }

    private function project(): Project
    {
        return Project::findOrFail($this->projectId);
    }

    private function match(int $id): ProjectMatch
    {
        $match = ProjectMatch::with(['customer', 'project'])->where('project_id', $this->projectId)->findOrFail($id);
        $this->authorize('update', $match);

        return $match;
    }
}
