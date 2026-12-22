<?php

namespace App\Actions\Imports;

use App\Actions\Inventory\AddUnits;
use App\Actions\Inventory\ImportUnits;
use App\Actions\Inventory\SaveUnit;
use App\Actions\Inventory\SaveUnitConfiguration;
use App\Actions\Projects\SaveProject;
use App\Domain\Imports\ProjectRows;
use App\Domain\Intake\NameMatcher;
use App\Domain\Support\MasterData;
use App\Enums\DuplicateChoice;
use App\Enums\ImportRowStatus;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Project;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Saves checked rows of one sheet of a project workbook, by the same Actions as the project screens. */
class ImportProjectRows
{
    /** @var array<string, Project>|null */
    private ?array $projects = null;

    public function __construct(
        private readonly SaveProject $saveProject,
        private readonly SaveUnitConfiguration $saveType,
        private readonly AddUnits $addUnits,
        private readonly SaveUnit $saveUnit,
        private readonly MasterData $masterData,
    ) {}

    /** @param  list<int>  $rowIds */
    public function handle(Import $import, string $sheet, array $rowIds): void
    {
        $this->projects = null;
        $checker = new ProjectRows($this->masterData);
        $new = [];

        foreach (ImportRow::query()->whereIn('id', $rowIds)->orderBy('id')->get() as $row) {
            $this->attempt($row, function (ImportRow $row) use ($import, $sheet, $checker, &$new) {
                $check = $checker->check($sheet, $row->data ?? []);

                if ($check->problems) {
                    return ['status' => ImportRowStatus::Failed, 'result' => $check->problems[0]['message']];
                }

                if ($sheet === 'projects') {
                    return $this->project($import, $check->values);
                }

                $project = $this->projectNamed((string) $check->values['project']);

                if ($sheet === 'types') {
                    return $this->type($import, $project, $check->values);
                }

                $values = $this->unitValues($project, $check->values);
                $unit = $project->units()->where('number', AddUnits::number($values['number']))->first();

                if ($unit) {
                    return $this->existing($import, 'Unit', fn (User $actor) => $this->saveUnit->handle($project, $unit, $values, $actor)->id);
                }

                // New units are added together: one by one, each would read the whole project again.
                $new[$project->id][$row->id] = $values;

                return null;
            });
        }

        foreach ($new as $projectId => $units) {
            $this->units($import, Project::findOrFail($projectId), $units);
        }
    }

    /** @param  callable(ImportRow): (array<string, mixed>|null)  $save */
    private function attempt(ImportRow $row, callable $save): void
    {
        try {
            DB::transaction(function () use ($row, $save) {
                $row = ImportRow::query()->lockForUpdate()->findOrFail($row->id);
                $result = $row->status === ImportRowStatus::Ready ? $save($row) : null;

                if ($result) {
                    $row->update($result);
                }
            }, 3);
        } catch (ValidationException $exception) {
            $row->update(['status' => ImportRowStatus::Failed, 'result' => mb_substr($exception->getMessage(), 0, 300)]);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function project(Import $import, array $values): array
    {
        $known = $this->all()[NameMatcher::key((string) $values['name'])] ?? null;

        if ($known) {
            // An empty cell means "not in this file", not "remove it".
            /** @var array{status: string} $filled */
            $filled = array_filter($values, fn (mixed $value) => $value !== null);

            return $this->existing($import, 'Project', fn () => $this->saveProject->handle($known, ['name' => $known->name] + $filled)->id);
        }

        // Taken out by an undone import: the name can only be used once, so the same project comes back.
        $removed = Project::onlyTrashed()->where('name', trim((string) $values['name']))->first();
        $removed?->restore();
        /** @var array{name: string, locality_id: int, status: string} $values */
        $project = $this->saveProject->handle($removed, $values);
        $this->projects = null;

        return ['status' => ImportRowStatus::Imported, 'result' => 'Project added', 'record_id' => $project->id, 'created_record' => true];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function type(Import $import, Project $project, array $values): array
    {
        $data = ['bhk' => (int) $values['bhk'], 'property_type_id' => (int) $values['property_type_id'], 'rate_per_saleable_sqft' => (float) $values['rate_per_saleable_sqft']];

        foreach (['saleable_min_sqft', 'saleable_max_sqft', 'carpet_min_sqft', 'carpet_max_sqft'] as $field) {
            $data[$field] = (int) $values[$field];
        }

        /** @var array{bhk: int, property_type_id: int, rate_per_saleable_sqft: float, saleable_min_sqft: int, saleable_max_sqft: int, carpet_min_sqft: int, carpet_max_sqft: int} $data */
        $known = ProjectRows::existingType($project->id, $data['bhk'], $data['property_type_id'], $data['saleable_min_sqft']);

        if ($known) {
            return $this->existing($import, 'Unit type', fn (User $actor) => $this->saveType->handle($project, $known, $data, $actor)->id);
        }

        $type = $this->saveType->handle($project, null, $data, $import->user);

        return ['status' => ImportRowStatus::Imported, 'result' => 'Unit type added', 'record_id' => $type->id, 'created_record' => true];
    }

    /**
     * @param  callable(User): int  $update
     * @return array<string, mixed>
     */
    private function existing(Import $import, string $what, callable $update): array
    {
        return $import->duplicates === DuplicateChoice::Update
            ? ['record_id' => $update($import->user), 'status' => ImportRowStatus::Updated, 'result' => "{$what} updated"]
            : ['status' => ImportRowStatus::Skipped, 'result' => "{$what} already exists"];
    }

    /** @param  array<int, array{number: string, tower: string|null, floor: int, unit_configuration_id: int, carpet_sqft: int, saleable_sqft: int, facing_id: int|null}>  $units  by row */
    private function units(Import $import, Project $project, array $units): void
    {
        try {
            DB::transaction(function () use ($import, $project, $units) {
                $before = Unit::query()->where('project_id', $project->id)->pluck('id', 'number');
                $this->addUnits->handle($project, array_values($units), $import->user);
                $after = Unit::query()->where('project_id', $project->id)->pluck('id', 'number');
                $added = [];

                foreach ($units as $rowId => $unit) {
                    $number = AddUnits::number($unit['number']);
                    $isNew = ! isset($before[$number]) && ! isset($added[$number]);
                    $added[$number] = true;

                    ImportRow::query()->whereKey($rowId)->update($isNew
                        ? ['status' => ImportRowStatus::Imported, 'result' => 'Unit added', 'record_id' => $after[$number], 'created_record' => true]
                        : ['status' => ImportRowStatus::Skipped, 'result' => 'The same unit is in the file twice']);
                }
            }, 3);
        } catch (ValidationException $exception) {
            ImportRow::query()->whereIn('id', array_keys($units))->where('status', ImportRowStatus::Ready)->update(['status' => ImportRowStatus::Failed, 'result' => mb_substr($exception->getMessage(), 0, 300)]);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array{number: string, tower: string|null, floor: int, unit_configuration_id: int, carpet_sqft: int, saleable_sqft: int, facing_id: int|null}
     */
    private function unitValues(Project $project, array $values): array
    {
        $saleable = (int) $values['saleable_sqft'];
        $type = ImportUnits::typeNamed($project->configurations->all(), (string) $values['type'], $saleable)
            ?? throw ValidationException::withMessages(['type' => "{$project->name} has no unit type \"{$values['type']}\""]);

        $saleable = $saleable ?: $type->saleable_min_sqft;
        $carpet = (int) $values['carpet_sqft'] ?: $type->carpet_min_sqft;

        if ($carpet > $saleable) {
            throw ValidationException::withMessages(['carpet' => 'Carpet area can\'t be more than saleable area']);
        }

        return ['number' => (string) $values['number'], 'tower' => $values['tower'], 'floor' => (int) $values['floor'], 'unit_configuration_id' => $type->id, 'carpet_sqft' => $carpet, 'saleable_sqft' => $saleable, 'facing_id' => $type->facing_id];
    }

    private function projectNamed(string $name): Project
    {
        return $this->all()[NameMatcher::key($name)] ?? throw ValidationException::withMessages(['project' => "{$name} isn't in the CRM"]);
    }

    /** @return array<string, Project> */
    private function all(): array
    {
        return $this->projects ??= Project::query()->with('configurations.propertyType')->get()->keyBy(fn (Project $project) => NameMatcher::key($project->name))->all();
    }
}
