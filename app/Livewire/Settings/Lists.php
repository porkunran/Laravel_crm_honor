<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\MoveMasterDataOption;
use App\Actions\Settings\SaveMasterDataOption;
use App\Actions\Settings\SetMasterDataOptionActive;
use App\Enums\BadgeColour;
use App\Enums\SystemStage;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\MasterDataGroup;
use App\Models\MasterDataOption;
use App\Rules\MasterDataOptionRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Lists')]
class Lists extends Component
{
    use WithFormFeedback;

    public const LABELS = ['label' => 'Name', 'colour' => 'Colour', 'system_meaning' => 'Meaning'];

    #[Locked]
    public MasterDataGroup $group;

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    public string $label = '';

    public ?string $colour = '';

    public ?string $system_meaning = '';

    public function mount(?MasterDataGroup $group = null): void
    {
        $this->authorize('viewAny', MasterDataOption::class);

        $this->group = $group?->exists ? $group : MasterDataGroup::query()->where('key', 'stage')->firstOrFail();
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, self::LABELS)) {
            $this->validateOnly($property, MasterDataOptionRules::rules($this->group, $this->editing()), MasterDataOptionRules::messages());
        }
    }

    public function create(): void
    {
        $this->authorize('create', MasterDataOption::class);

        $this->reset('editingId', 'label', 'colour', 'system_meaning');
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $option = $this->option($id);

        $this->editingId = $option->id;
        $this->label = $option->label;
        $this->colour = $option->colour->value ?? '';
        $this->system_meaning = $option->system_meaning->value ?? '';
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function save(SaveMasterDataOption $action): void
    {
        $option = $this->editing();
        $option ? $this->authorize('update', $option) : $this->authorize('create', MasterDataOption::class);
        abort_if(! $option && ! $this->canAdd(), 403);

        $this->submit(fn () => $action->handle(
            $this->group,
            $option,
            $this->validate(MasterDataOptionRules::rules($this->group, $option), MasterDataOptionRules::messages()),
        ));

        $this->formOpen = false;
        $this->notify('List saved');
    }

    public function move(int $id, int $direction, MoveMasterDataOption $action): void
    {
        $action->handle($this->option($id), $direction);
    }

    public function setActive(int $id, bool $active, SetMasterDataOptionActive $action): void
    {
        $option = $this->option($id);

        try {
            $action->handle($option, $active);
        } catch (ValidationException $exception) {
            $this->notify($exception->getMessage(), 'warning');

            return;
        }

        $this->notify($active ? "{$option->label} is available again" : "{$option->label} is hidden from new entries. Old records keep it.");
    }

    public function render(): View
    {
        $this->authorize('viewAny', MasterDataOption::class);

        return view('livewire.settings.lists', [
            'groups' => MasterDataGroup::query()->orderBy('id')->get(),
            'options' => $this->group->options()->get(),
            'canAdd' => $this->canAdd(),
            'editing' => $this->editing(),
            'colours' => collect(BadgeColour::cases())->mapWithKeys(fn (BadgeColour $colour) => [$colour->value => $colour->label()])->all(),
            'meanings' => collect(SystemStage::cases())->mapWithKeys(fn (SystemStage $stage) => [$stage->value => $stage->label()])->all(),
        ]);
    }

    private function canAdd(): bool
    {
        return ! in_array($this->group->key, SaveMasterDataOption::FIXED_GROUPS, true);
    }

    private function option(int $id): MasterDataOption
    {
        $option = MasterDataOption::query()->where('group_id', $this->group->id)->findOrFail($id);
        $this->authorize('update', $option);

        return $option;
    }

    private function editing(): ?MasterDataOption
    {
        return $this->editingId ? MasterDataOption::query()->where('group_id', $this->group->id)->findOrFail($this->editingId) : null;
    }
}
