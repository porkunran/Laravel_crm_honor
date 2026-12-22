<?php

namespace App\Livewire\Projects;

use App\Actions\Inventory\BlockUnit;
use App\Actions\Inventory\ReleaseUnit;
use App\Actions\Inventory\RemoveUnit;
use App\Actions\Inventory\SaveUnit;
use App\Domain\Support\MasterData;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Lead;
use App\Models\Unit;
use App\Models\UnitConfiguration;
use App\Rules\UnitRules;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** One unit from the grid: its price, and what may be done with it now. */
class UnitSheet extends Component
{
    use WithActor, WithFormFeedback;

    public const LABELS = ['lead_id' => 'Lead', 'until_date' => 'Hold until', 'until_time' => 'Time', 'number' => 'Unit number', 'floor' => 'Floor', 'unit_configuration_id' => 'Unit type', 'saleable_sqft' => 'Saleable area', 'carpet_sqft' => 'Carpet area', 'facing_id' => 'Facing'];

    public const MODES = ['view', 'block', 'book', 'hold', 'edit'];

    public bool $open = false;

    #[Locked]
    public ?int $unitId = null;

    #[Locked]
    public string $mode = 'view';

    public ?int $lead_id = null;

    public ?string $until_date = null;

    public string $until_time = '18:00';

    public string $number = '';

    public string $floor = '';

    public string $unit_configuration_id = '';

    public string $saleable_sqft = '';

    public string $carpet_sqft = '';

    public string $facing_id = '';

    #[On('open-unit')]
    public function show(int $unit): void
    {
        $this->unitId = $unit;
        $this->unit();
        $this->start('view');
        $this->open = true;
    }

    public function start(string $mode): void
    {
        abort_unless(in_array($mode, self::MODES, true), 404);
        $unit = $this->unit();

        if ($mode === 'hold') {
            $this->authorize('extendBlock', $unit);
            $this->until_date = app(BlockUnit::class)->latest()->toDateString();
        } elseif ($mode === 'edit') {
            $this->authorize('update', $unit);

            foreach (['number', 'floor', 'unit_configuration_id', 'saleable_sqft', 'carpet_sqft', 'facing_id'] as $field) {
                $this->{$field} = (string) $unit->{$field};
            }
        }

        $this->reset('lead_id');
        $this->clearFormFeedback();
        $this->mode = $mode;
    }

    public function save(BlockUnit $block, SaveUnit $saveUnit): void
    {
        $unit = $this->unit();

        $done = match ($this->mode) {
            'block' => $this->block($unit, $block),
            'hold' => $this->hold($unit, $block),
            'edit' => $this->edit($unit, $saveUnit),
            'book' => $this->book($unit),
            default => abort(404),
        };

        $this->open = false;

        if ($done) {
            $this->finish($done);
        }
    }

    /** Opens the booking form for the lead this unit is held for. */
    public function bookHeld(): void
    {
        $unit = $this->unit();
        abort_unless($unit->blockedLead !== null, 404);
        $this->authorize('update', $unit->blockedLead);

        $this->open = false;
        $this->openBooking($unit->blockedLead, $unit);
    }

    public function release(ReleaseUnit $action): void
    {
        $unit = $this->unit();
        $this->authorize('release', $unit);

        if ($this->attempt(fn () => $action->handle($unit, $this->actor()), "Unit {$unit->number} is available again")) {
            $this->finish();
        }
    }

    public function remove(RemoveUnit $action): void
    {
        $unit = $this->unit();
        $this->authorize('delete', $unit);

        if ($this->attempt(fn () => $action->handle($unit), "Unit {$unit->number} removed")) {
            $this->finish();
        }
    }

    public function render(MasterData $masterData, BlockUnit $block): View
    {
        $unit = $this->open ? $this->unit() : null;

        return view('livewire.projects.unit-sheet', [
            'unit' => $unit,
            'leads' => $unit && in_array($this->mode, ['block', 'book'], true) ? $this->leadsFor($unit) : [],
            'types' => $unit && $this->mode === 'edit' ? $unit->project->configurations()->with('propertyType')->get()->mapWithKeys(fn (UnitConfiguration $type) => [$type->id => $type->name().' · '.$type->sizeLabel()])->all() : [],
            'latestHold' => $block->latest(),
            'facings' => $masterData->labels('facing'),
            'maySeeLead' => $unit?->blockedLead && $this->actor()->can('view', $unit->blockedLead),
            'maySeeBooking' => $unit?->booking && $this->actor()->can('view', $unit->booking),
        ]);
    }

    private function block(Unit $unit, BlockUnit $action): string
    {
        $lead = $this->submit(function () use ($unit, $action) {
            $lead = $this->chosenLead();
            $action->handle($unit, $lead, $this->actor());

            return $lead;
        });

        return "Unit {$unit->number} is blocked for {$lead->customer->name} for ".BlockUnit::HOURS.' hours';
    }

    private function hold(Unit $unit, BlockUnit $action): string
    {
        $this->authorize('extendBlock', $unit);
        abort_unless($unit->blockedLead !== null, 404);

        $this->submit(function () use ($unit, $action) {
            $this->validate(['until_date' => ['required', 'date_format:Y-m-d'], 'until_time' => ['required', 'date_format:H:i']], ['until_date.*' => 'Pick a date', 'until_time.*' => 'Pick a time']);
            $action->handle($unit, $unit->blockedLead, $this->actor(), CarbonImmutable::parse("{$this->until_date} {$this->until_time}"));
        });

        return "Unit {$unit->number} is held longer";
    }

    private function edit(Unit $unit, SaveUnit $action): string
    {
        $this->authorize('update', $unit);

        $this->submit(function () use ($unit, $action) {
            $data = $this->validate(array_diff_key(UnitRules::rules($unit->project), ['tower' => true]), UnitRules::messages());
            $action->handle($unit->project, $unit, ['number' => $data['number'], 'floor' => (int) $data['floor'], 'unit_configuration_id' => (int) $data['unit_configuration_id'], 'saleable_sqft' => (int) $data['saleable_sqft'], 'carpet_sqft' => (int) $data['carpet_sqft'], 'facing_id' => (int) $data['facing_id'] ?: null], $this->actor());
        });

        return "Unit {$unit->number} saved";
    }

    private function book(Unit $unit): null
    {
        $this->openBooking($this->submit(fn () => $this->chosenLead()), $unit);

        return null;
    }

    private function openBooking(Lead $lead, Unit $unit): void
    {
        $this->dispatch('open-stage', lead: $lead->id, stage: app(MasterData::class)->option('stage.won')->id, unit: $unit->id);
    }

    private function chosenLead(): Lead
    {
        $this->validate(['lead_id' => ['required', 'integer']], ['lead_id.*' => 'Choose the lead from the list']);
        $lead = Lead::with('customer')->findOrFail($this->lead_id);
        $this->authorize('update', $lead);

        return $lead;
    }

    /** @return array<int, string> open leads for this project, or for none yet, that this person works */
    private function leadsFor(Unit $unit): array
    {
        return Lead::query()->open()->visibleTo($this->actor())->where(fn ($query) => $query->where('project_id', $unit->project_id)->orWhereNull('project_id'))
            ->with('customer')->orderByRaw('project_id is null')->latest('id')->limit(500)->get()->mapWithKeys(fn (Lead $lead) => [$lead->id => "{$lead->customer->name} · {$lead->code}"])->all();
    }

    private function finish(?string $message = null): void
    {
        $this->open = false;
        $this->dispatch('project-updated');

        if ($message) {
            $this->notify($message);
        }
    }

    private function unit(): Unit
    {
        $unit = Unit::with(['project', 'tower', 'configuration.propertyType', 'facing', 'blockedLead.customer', 'blocker', 'booking.customer', 'booking.lead'])->findOrFail($this->unitId);
        $this->authorize('view', $unit);
        abort_if($unit->project->is_draft && ! $this->actor()->can(PermissionName::ManageProjects->value), 404);

        return $unit;
    }
}
