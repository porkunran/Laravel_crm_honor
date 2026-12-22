<?php

namespace App\Livewire\Pipeline;

use App\Actions\Leads\ChangeStage;
use App\Domain\Support\MasterData;
use App\Enums\FollowUpType;
use App\Enums\PermissionName;
use App\Enums\SystemStage;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\User;
use App\Queries\LeadListQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Open leads by stage. Drag a card to move it; Won, Lost and a visit ask for their details first. */
#[Title('Pipeline')]
#[On('lead-updated')]
class Board extends Component
{
    use WithFormFeedback;

    private const PER_COLUMN = 50;

    #[Url(except: '')]
    public string $project = '';

    #[Url(except: '')]
    public ?string $owner = '';

    /** Changes when a drop is not final, so the card is drawn back in its own column. */
    public int $drawing = 0;

    public function mount(): void
    {
        $this->authorize('viewAny', Lead::class);
    }

    public function drop(int $leadId, int $position, string $stageId, ChangeStage $action): void
    {
        $lead = Lead::findOrFail($leadId);
        $this->authorize('update', $lead);

        $stage = MasterDataOption::query()->whereRelation('group', 'key', 'stage')->findOrFail((int) $stageId);
        $this->drawing++;

        if ($stage->id === $lead->stage_id) {
            return;
        }

        $asksFirst = ! $stage->system_meaning?->isOpen()
            || ($stage->system_meaning === SystemStage::VisitScheduled && $lead->nextFollowUp?->type !== FollowUpType::Visit);

        if ($asksFirst) {
            $this->dispatch('open-stage', lead: $lead->id, stage: $stage->id);

            return;
        }

        $action->handle($lead, $stage, $this->user());
        $this->notify("{$lead->customer->name} moved to {$stage->label}");
    }

    public function render(LeadListQuery $leads, MasterData $masterData): View
    {
        $user = $this->user();
        $isManager = $user->can(PermissionName::ViewTeam->value);
        $filters = ['project' => $this->project, 'owner' => (string) $this->owner];
        $stages = $masterData->choices('stage');

        return view('livewire.pipeline.board', [
            'columns' => $stages->filter(fn (MasterDataOption $stage) => (bool) $stage->system_meaning?->isOpen())->map(function (MasterDataOption $stage) use ($leads, $user, $filters) {
                $query = $leads->get($user, filters: $filters + ['stage' => (string) $stage->id]);

                return ['stage' => $stage, 'total' => $query->count(), 'leads' => $query->limit(self::PER_COLUMN)->get()];
            }),
            'endings' => $stages->filter(fn (MasterDataOption $stage) => ! $stage->system_meaning?->isOpen()),
            'projects' => ['any' => 'Any / not sure'] + Project::query()->orderBy('name')->pluck('name', 'id')->all(),
            'people' => $isManager ? User::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
