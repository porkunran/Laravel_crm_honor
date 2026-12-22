<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\SaveLocality;
use App\Actions\Settings\SetLocalityActive;
use App\Enums\LocalityType;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Locality;
use App\Rules\LocalityRules;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Locations')]
class Locations extends Component
{
    use WithFormFeedback;

    public const LABELS = ['name' => 'Name', 'parent_id' => 'Corridor', 'aliases' => 'Other spellings'];

    #[Url(as: 'q', except: '')]
    public string $search = '';

    public bool $formOpen = false;

    #[Locked]
    public ?int $editingId = null;

    /** Whether the open form is for a locality (true) or a corridor (false). */
    #[Locked]
    public bool $isLocality = true;

    public string $name = '';

    public ?int $parent_id = null;

    public ?string $aliases = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Locality::class);
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, self::LABELS)) {
            $this->validateOnly($property, $this->formRules(), LocalityRules::messages());
        }
    }

    public function create(?int $corridorId = null): void
    {
        $this->authorize('create', Locality::class);

        $this->reset('editingId', 'name', 'aliases');
        $this->isLocality = $corridorId !== null;
        $this->parent_id = $corridorId;
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function edit(int $id): void
    {
        $locality = Locality::findOrFail($id);
        $this->authorize('update', $locality);

        $this->editingId = $locality->id;
        $this->isLocality = $locality->type === LocalityType::Locality;
        $this->name = $locality->name;
        $this->parent_id = $locality->parent_id;
        $this->aliases = implode(', ', $locality->aliases ?? []);
        $this->clearFormFeedback();
        $this->formOpen = true;
    }

    public function save(SaveLocality $action): void
    {
        $locality = $this->editing();
        $locality ? $this->authorize('update', $locality) : $this->authorize('create', Locality::class);

        $this->submit(fn () => $action->handle($locality, $this->validate($this->formRules(), LocalityRules::messages())));

        $this->formOpen = false;
        $this->notify('Location saved');
    }

    public function setActive(int $id, bool $active, SetLocalityActive $action): void
    {
        $locality = Locality::findOrFail($id);
        $this->authorize('update', $locality);

        $action->handle($locality, $active);
        $this->formOpen = false;
        $this->notify($active ? "{$locality->name} is available again" : "{$locality->name} is hidden from new entries");
    }

    public function render(): View
    {
        $this->authorize('viewAny', Locality::class);

        $term = trim($this->search);
        $matches = fn (Builder $query) => $query->whereLike('name', "%{$term}%")->orWhereLike('aliases', "%{$term}%");

        return view('livewire.settings.locations', [
            'corridors' => Locality::query()->where('type', LocalityType::Corridor)
                ->when($term !== '', fn (Builder $query) => $query->where(fn (Builder $any) => $any->whereLike('name', "%{$term}%")->orWhereHas('localities', fn (Builder $child) => $child->where($matches))))
                ->with(['localities' => fn ($query) => $query->when($term !== '', fn ($children) => $children->where(fn (Builder $any) => $any->where($matches)
                    ->orWhereHas('corridor', fn (Builder $parent) => $parent->whereLike('name', "%{$term}%"))))])
                ->orderBy('id')->get(),
            'corridorOptions' => $this->formOpen ? Locality::query()->where('type', LocalityType::Corridor)->orderBy('name')->pluck('name', 'id')->all() : [],
            'editing' => $this->editing(),
        ]);
    }

    /** @return array<string, list<mixed>> */
    private function formRules(): array
    {
        $rules = LocalityRules::rules($this->isLocality ? $this->parent_id : null, $this->editing());

        if ($this->isLocality) {
            $rules['parent_id'][0] = 'required';
        }

        return $rules;
    }

    private function editing(): ?Locality
    {
        return $this->editingId ? Locality::findOrFail($this->editingId) : null;
    }
}
