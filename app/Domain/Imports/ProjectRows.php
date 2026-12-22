<?php

namespace App\Domain\Imports;

use App\Actions\Inventory\AddUnits;
use App\Domain\Intake\Lookups;
use App\Domain\Intake\NameMatcher;
use App\Domain\Intake\RequirementText;
use App\Domain\Support\MasterData;
use App\Enums\ImportKind;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Unit;
use App\Models\UnitConfiguration;
use App\Rules\ProjectRules;
use App\Rules\UnitRules;
use Illuminate\Support\Facades\Validator;

/**
 * Checks the Projects, Unit types and Units sheets with the rules of the project screens. A row may
 * refer to something the same file adds, so the sheets are checked in order.
 */
final class ProjectRows
{
    private readonly Lookups $lookups;

    /** @var array<string, array{id: int|null, name: string, closed: bool}> every project a row may name */
    private array $projects = [];

    /** @var array<string, array<string, true>> the unit type names of each project */
    private array $types = [];

    /** @var array<string, array<string, int>> unit numbers each project already has */
    private array $units = [];

    /** @var array<int, string> */
    private readonly array $kinds;

    public function __construct(MasterData $masterData)
    {
        $this->lookups = new Lookups;
        $this->kinds = $masterData->labels('property_type');

        foreach (Project::query()->with('configurations.propertyType')->get() as $project) {
            $key = NameMatcher::key($project->name);
            $this->projects[$key] = ['id' => $project->id, 'name' => $project->name, 'closed' => $project->status === ProjectStatus::Closed];

            foreach ($project->configurations as $type) {
                $this->types[$key][NameMatcher::key($type->name())] = true;
            }
        }
    }

    /** @param  array<string, string>  $row */
    public function check(string $sheet, array $row): RowCheck
    {
        $row += array_fill_keys(array_keys(ImportColumns::sheets(ImportKind::Projects)[$sheet]['columns']), '');

        return match ($sheet) {
            'projects' => $this->project($row),
            'types' => $this->type($row),
            default => $this->unit($row),
        };
    }

    /** @param  array<string, string>  $row */
    private function project(array $row): RowCheck
    {
        $check = new RowCheck;
        $check->matchKey = $key = NameMatcher::key($row['name']);
        $known = $this->projects[$key] ?? null;
        $check->isExisting = $known !== null;

        $statuses = ProjectStatus::choices();
        $status = collect($statuses)->search(fn (string $label, string $value) => in_array(NameMatcher::key($row['status']), [NameMatcher::key($label), NameMatcher::key($value)], true)) ?: null;
        $possession = $row['possession'] === '' ? null : RowCheck::date($row['possession']);
        $locality = $this->lookups->locality($row['location']);

        $data = ['name' => $row['name'], 'locality_id' => $locality, 'status' => $status, 'address' => $row['address'] ?: null, 'rera_number' => $row['rera'] ?: null];
        $rules = array_intersect_key(ProjectRules::rules($known ? Project::find($known['id']) : null), $data);
        // Known here already: a match is an update, and the location came from the list.
        $rules['name'] = ['required', 'string', 'min:2', 'max:100'];
        $rules['locality_id'] = ['nullable'];
        $this->validate($check, $data, $rules, ProjectRules::messages(), ['name' => 'name', 'status' => 'status', 'address' => 'address', 'rera_number' => 'rera']);

        if ($locality === null) {
            $closest = NameMatcher::closest($row['location'], $this->lookups->localities());
            $name = $closest ? $this->lookups->localities()[$closest] : null;
            $check->problem('location', $row['location'] === '' ? 'Location is required' : 'Not found in locations', $name ? "Use \"{$name}\"" : null, $name ? ['location' => $name] : null);
        }

        if ($row['possession'] !== '' && $possession === null) {
            $check->problem('possession', 'Not a real date. Write it as dd/mm/yyyy');
        }

        $check->values = $data + ['possession_on' => $possession?->toDateString()];

        if (! $check->problems) {
            $this->projects[$key] = $known ?? ['id' => null, 'name' => trim($row['name']), 'closed' => $status === ProjectStatus::Closed->value];
        }

        return $check;
    }

    /** @param  array<string, string>  $row */
    private function type(array $row): RowCheck
    {
        $check = new RowCheck;
        $project = $this->parent($check, $row['project']);
        $kind = $row['kind'] === '' ? $this->apartment() : Lookups::find($row['kind'], $this->kinds);
        $number = fn (string $text): ?string => $text === '' ? null : str_replace([',', '₹', ' '], '', $text);
        $bhk = RequirementText::bhk($row['bhk']) ?? (preg_match('/^\s*([1-9])\s*\+?\s*$/', $row['bhk'], $parts) === 1 ? min(4, (int) $parts[1]) : null);

        $data = [
            'bhk' => $bhk, 'saleable_min_sqft' => $number($row['saleable_from']), 'saleable_max_sqft' => $number($row['saleable_to']),
            'carpet_min_sqft' => $number($row['carpet_from']), 'carpet_max_sqft' => $number($row['carpet_to']), 'rate_per_saleable_sqft' => $number($row['rate']),
        ];
        $this->validate($check, $data, array_intersect_key(UnitRules::configuration($data), $data), UnitRules::configurationMessages(),
            ['bhk' => 'bhk', 'saleable_min_sqft' => 'saleable_from', 'saleable_max_sqft' => 'saleable_to', 'carpet_min_sqft' => 'carpet_from', 'carpet_max_sqft' => 'carpet_to', 'rate_per_saleable_sqft' => 'rate']);

        if ($kind === null) {
            $check->problem('kind', 'Choose one of: '.implode(', ', $this->kinds));
        }

        $check->values = ['project' => $row['project'], 'property_type_id' => $kind] + array_map(fn (mixed $value) => is_string($value) ? (float) $value : $value, $data);

        if (! $check->problems && $project !== null) {
            $check->matchKey = implode('|', [$project, $bhk, $kind, (int) $data['saleable_min_sqft']]);
            $id = $this->projects[$project]['id'];
            $check->isExisting = $id !== null && self::existingType($id, (int) $bhk, (int) $kind, (int) $data['saleable_min_sqft']) !== null;
            $name = ($bhk >= 4 ? '4+' : $bhk).' BHK'.($kind === $this->apartment() ? '' : ' '.$this->kinds[$kind]);
            $this->types[$project][NameMatcher::key($name)] = true;
        }

        return $check;
    }

    /** @param  array<string, string>  $row */
    private function unit(array $row): RowCheck
    {
        $check = new RowCheck;
        $project = $this->parent($check, $row['project']);
        $area = fn (string $text): ?string => $text === '' ? null : str_replace([',', ' '], '', $text);

        $data = ['number' => $row['number'], 'tower' => $row['tower'] ?: null, 'floor' => $row['floor'] === '' ? 0 : $row['floor'], 'saleable_sqft' => $area($row['saleable']), 'carpet_sqft' => $area($row['carpet'])];
        $rules = array_intersect_key(UnitRules::rules(), $data);
        // Left empty, the sizes come from the unit type.
        $rules['saleable_sqft'][0] = 'nullable';
        $rules['carpet_sqft'] = $data['saleable_sqft'] === null ? ['nullable', 'integer', 'between:100,20000'] : ['nullable', ...array_slice($rules['carpet_sqft'], 1)];
        $this->validate($check, $data, $rules, UnitRules::messages(), ['number' => 'number', 'tower' => 'tower', 'floor' => 'floor', 'saleable_sqft' => 'saleable', 'carpet_sqft' => 'carpet']);

        if ($project !== null && ! isset($this->types[$project][NameMatcher::key($row['type'])])) {
            $check->problem('type', $row['type'] === '' ? 'Fill in the unit type, such as 2 BHK' : "{$this->projects[$project]['name']} has no unit type \"{$row['type']}\"");
        }

        if (NameMatcher::key($row['status']) !== 'available') {
            $check->problem('status', $row['status'] === '' ? 'Status is required' : 'Can only be Available. Enter units already sold as bookings', 'Use "Available"', ['status' => 'Available']);
        }

        $check->values = ['project' => $row['project'], 'type' => $row['type']] + $data;

        if (! $check->problems && $project !== null) {
            $number = AddUnits::number($row['number']);
            $check->matchKey = "{$project}|{$number}";
            $id = $this->projects[$project]['id'];
            $this->units[$project] ??= $id ? Unit::query()->where('project_id', $id)->pluck('id', 'number')->all() : [];
            $check->isExisting = isset($this->units[$project][$number]);
        }

        return $check;
    }

    public static function existingType(int $projectId, int $bhk, int $kind, int $saleableFrom): ?UnitConfiguration
    {
        return UnitConfiguration::query()->where('project_id', $projectId)->where('bhk', $bhk)->where('property_type_id', $kind)->where('saleable_min_sqft', $saleableFrom)->first();
    }

    private function parent(RowCheck $check, string $name): ?string
    {
        $key = NameMatcher::key($name);
        $project = $this->projects[$key] ?? null;

        if ($project && ! $project['closed']) {
            return $key;
        }

        if ($project) {
            $check->problem('project', "{$project['name']} is closed, so it can't be changed");

            return null;
        }

        $names = array_map(fn (array $known) => $known['name'], $this->projects);
        $closest = NameMatcher::closest($name, $names);
        $check->problem('project', $name === '' ? 'Project is required' : 'Not in the CRM, and not a correct row of the Projects sheet', $closest ? "Use \"{$names[$closest]}\"" : null, $closest ? ['project' => $names[$closest]] : null);

        return null;
    }

    private function apartment(): ?int
    {
        return Lookups::find(app(MasterData::class)->option('property_type.apartment')->label, $this->kinds);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, list<mixed>>  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $fields  rule name => our column
     */
    private function validate(RowCheck $check, array $data, array $rules, array $messages, array $fields): void
    {
        $errors = Validator::make($data, $rules, $messages)->errors();

        foreach ($fields as $rule => $field) {
            if ($errors->has($rule)) {
                $check->problem($field, $errors->first($rule));
            }
        }
    }
}
