<?php

namespace App\Livewire\Projects;

use App\Actions\Inventory\ChangePrices;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Changes the rate of several unit types at once, showing the new rates before saving. */
class PriceSheet extends Component
{
    use WithActor, WithFormFeedback;

    public const LABELS = ['types' => 'Unit types', 'how' => 'Change', 'value' => 'By how much'];

    public const WAYS = ['percent' => 'By %', 'amount' => 'By ₹ / sq ft', 'set' => 'New rate'];

    public bool $open = false;

    #[Locked]
    public ?int $projectId = null;

    /** @var list<int|string> */
    public array $types = [];

    public string $how = 'percent';

    public string $value = '';

    #[On('open-prices')]
    public function show(int $project): void
    {
        $this->projectId = $project;
        $this->reset('how', 'value');
        $this->types = array_map(strval(...), $this->project()->configurations()->pluck('id')->all());
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function save(ChangePrices $action): void
    {
        $project = $this->project();

        $changed = $this->submit(function () use ($project, $action) {
            $this->validate([
                'types' => ['required', 'array'], 'types.*' => ['integer'], 'how' => ['required', Rule::in(array_keys(self::WAYS))],
                'value' => ['required', 'numeric', 'decimal:0,2', $this->how === 'percent' ? 'between:-50,100' : 'between:-50000,50000'],
            ], ['types.*' => 'Choose at least one unit type', 'how.*' => 'Choose how to change the price', 'value.*' => $this->how === 'percent' ? 'Enter a percentage from -50 to 100. Use - to lower the price.' : 'Enter an amount in rupees per sq ft']);

            return $action->handle($project, array_map(intval(...), $this->types), $this->how, (float) $this->value, $this->actor());
        });

        $this->open = false;
        $this->notify("New prices saved for {$changed} unit ".($changed === 1 ? 'type' : 'types'));
        $this->dispatch('project-updated');
    }

    public function render(): View
    {
        $project = $this->open ? $this->project() : null;

        return view('livewire.projects.price-sheet', [
            'configurations' => $project?->configurations()->with('propertyType')->get() ?? collect(),
            'history' => $project?->prices()->with(['configuration.propertyType', 'changedBy'])->whereNotNull('previous_rate')->latest('id')->limit(5)->get() ?? collect(),
        ]);
    }

    private function project(): Project
    {
        $project = Project::findOrFail($this->projectId);
        $this->authorize('update', $project);

        return $project;
    }
}
