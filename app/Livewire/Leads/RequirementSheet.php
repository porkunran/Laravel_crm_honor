<?php

namespace App\Livewire\Leads;

use App\Actions\Customers\SaveRequirement;
use App\Domain\Support\MasterData;
use App\Livewire\Concerns\WithLeadSheet;
use App\Livewire\Concerns\WithLocalities;
use App\Models\CustomerRequirement;
use App\Rules\RequirementRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

/** What the customer is looking for on this lead. */
class RequirementSheet extends Component
{
    use WithLeadSheet, WithLocalities;

    public const LABELS = [
        'bhk' => 'Bedrooms', 'budget_min' => 'Minimum budget', 'budget_max' => 'Maximum budget', 'locality_ids' => 'Preferred locations', 'area_min_sqft' => 'Area from', 'area_max_sqft' => 'Area to',
        'rate_max' => 'Rate', 'purpose_id' => 'Purpose', 'timeline_id' => 'Timeline', 'notes' => 'Notes',
    ];

    private const NUMBERS = ['bhk', 'area_min_sqft', 'area_max_sqft', 'purpose_id', 'timeline_id', 'notes'];

    public string $bhk = '';

    public string $budget_min = '';

    public string $budget_max = '';

    public string $area_min_sqft = '';

    public string $area_max_sqft = '';

    public string $rate_max = '';

    public string $purpose_id = '';

    public string $timeline_id = '';

    public string $notes = '';

    #[On('open-requirement')]
    public function show(int $lead): void
    {
        $requirement = $this->openFor($lead)->requirement ?? new CustomerRequirement;

        foreach (self::NUMBERS as $field) {
            $this->{$field} = (string) $requirement->{$field};
        }

        $this->rate_max = $requirement->rate_max === null ? '' : (string) (float) $requirement->rate_max;
        $this->budget_min = $this->typed($requirement->budget_min);
        $this->budget_max = $this->typed($requirement->budget_max);
        $this->locality_ids = array_values($requirement->exists ? $requirement->localities->modelKeys() : []);
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, self::LABELS)) {
            $this->validateOnly($property, RequirementRules::rules($this->all()), RequirementRules::messages());
        }
    }

    public function save(SaveRequirement $action): void
    {
        $lead = $this->lead();

        $this->submit(function () use ($lead, $action) {
            $data = $this->validate(RequirementRules::rules($this->all()), RequirementRules::messages());
            $requirement = $action->handle($lead->customer, $lead->requirement, RequirementRules::values($data), $this->actor());

            if ($lead->requirement_id === null) {
                $lead->update(['requirement_id' => $requirement->id]);
            }
        });

        $this->saved('Requirement saved');
    }

    public function render(MasterData $masterData): View
    {
        return view('livewire.leads.requirement-sheet', [
            'lead' => $this->open ? $this->lead() : null,
            'localityNames' => $this->open ? $this->localityNames() : [],
            'purposes' => $this->open ? $masterData->labels('purpose') : [],
            'timelines' => $this->open ? $masterData->labels('timeline') : [],
        ]);
    }

    /** 4500000 → "45 L", ready to edit. */
    private function typed(?int $rupees): string
    {
        return match (true) {
            $rupees === null => '',
            $rupees >= 10_000_000 => rtrim(rtrim(number_format($rupees / 10_000_000, 7, '.', ''), '0'), '.').' Cr',
            default => rtrim(rtrim(number_format($rupees / 100_000, 5, '.', ''), '0'), '.').' L',
        };
    }
}
