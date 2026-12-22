<?php

namespace App\Livewire\Access;

use App\Actions\Access\SaveTeam;
use App\Enums\RoleName;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Team;
use App\Models\User;
use App\Rules\TeamRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Teams')]
class Teams extends Component
{
    use WithFormFeedback;

    public const LABELS = ['name' => 'Team name', 'manager_id' => 'Manager'];

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public ?int $manager_id = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Team::class);
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, self::LABELS)) {
            $this->validateOnly($property, TeamRules::rules($this->editing()), TeamRules::messages());
        }
    }

    public function create(): void
    {
        $this->authorize('create', Team::class);

        $this->reset('editingId', 'name', 'manager_id');
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $team = Team::findOrFail($id);
        $this->authorize('update', $team);

        $this->editingId = $team->id;
        $this->name = $team->name;
        $this->manager_id = $team->manager_id;
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function save(SaveTeam $action): void
    {
        $team = $this->editing();
        $team ? $this->authorize('update', $team) : $this->authorize('create', Team::class);

        $this->submit(fn () => $action->handle($team, $this->validate(TeamRules::rules($team), TeamRules::messages())));

        $this->formOpen = false;
        $this->notify('Team saved');
    }

    public function render(): View
    {
        $this->authorize('viewAny', Team::class);

        return view('livewire.access.teams', [
            'teams' => Team::query()->with('manager')->withCount(['members' => fn ($query) => $query->where('is_active', true)])->orderBy('name')->get(),
            'managers' => $this->formOpen
                ? User::query()->role([RoleName::Manager->value, RoleName::Admin->value])->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()
                : [],
        ]);
    }

    private function editing(): ?Team
    {
        return $this->editingId ? Team::findOrFail($this->editingId) : null;
    }
}
