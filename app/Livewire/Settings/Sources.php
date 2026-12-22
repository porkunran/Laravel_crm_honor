<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\MoveLeadSource;
use App\Actions\Settings\SaveLeadSource;
use App\Actions\Settings\SetLeadSourceActive;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\LeadSource;
use App\Rules\LeadSourceRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Where leads come from, as offered in forms and shown in reports. */
#[Title('Lead sources')]
class Sources extends Component
{
    use WithFormFeedback;

    public const LABELS = ['name' => 'Name'];

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public function mount(): void
    {
        $this->authorize('create', LeadSource::class);
    }

    public function updatedName(): void
    {
        $this->validateOnly('name', LeadSourceRules::rules($this->editing()), LeadSourceRules::messages());
    }

    public function create(): void
    {
        $this->authorize('create', LeadSource::class);
        $this->reset('editingId', 'name');
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $source = $this->source($id);
        $this->editingId = $source->id;
        $this->name = $source->name;
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function save(SaveLeadSource $action): void
    {
        $this->authorize('create', LeadSource::class);
        $source = $this->editing();
        $this->submit(fn () => $action->handle($source, $this->validate(LeadSourceRules::rules($source), LeadSourceRules::messages())['name']));

        $this->formOpen = false;
        $this->notify('Source saved');
    }

    public function move(int $id, int $direction, MoveLeadSource $action): void
    {
        $action->handle($this->source($id), $direction);
    }

    public function setActive(int $id, bool $active, SetLeadSourceActive $action): void
    {
        $source = $this->source($id);
        $this->attempt(fn () => $action->handle($source, $active), $active ? "{$source->name} is offered again" : "{$source->name} is hidden from forms. Its leads keep it.");
    }

    public function render(): View
    {
        $this->authorize('create', LeadSource::class);

        return view('livewire.settings.sources', ['sources' => LeadSource::query()->orderBy('sort_order')->orderBy('id')->get(), 'editing' => $this->editing()]);
    }

    private function source(int $id): LeadSource
    {
        $source = LeadSource::findOrFail($id);
        $this->authorize('update', $source);

        return $source;
    }

    private function editing(): ?LeadSource
    {
        return $this->editingId ? LeadSource::findOrFail($this->editingId) : null;
    }
}
