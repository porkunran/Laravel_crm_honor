<?php

namespace App\Actions\Inventory;

use App\Exports\UnitTemplate;
use App\Imports\UnitSheet;
use App\Models\Project;
use App\Models\UnitConfiguration;
use App\Models\User;
use App\Rules\UnitRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;
use Throwable;

/** Reads units from the Excel template. If any row needs fixing nothing is saved, and every problem is listed with its row. */
class ImportUnits
{
    public const MOST = 2_000;

    public function __construct(private readonly AddUnits $addUnits) {}

    /** @return array{added: int, skipped: int, errors: list<string>} */
    public function handle(Project $project, UploadedFile $file, User $actor): array
    {
        $rows = $this->read($file);
        $types = $project->configurations()->with('propertyType')->get();
        $units = [];
        $errors = [];

        foreach ($rows as $line => $row) {
            $type = self::typeNamed($types->all(), (string) $row['type'], (int) $row['saleable']);
            $problems = $this->problems($row, $type);

            if ($problems) {
                $errors[] = "Row {$line}: ".implode('. ', $problems);

                continue;
            }

            $units[] = [
                'number' => (string) $row['number'], 'tower' => (string) $row['tower'], 'floor' => (int) $row['floor'], 'unit_configuration_id' => (int) $type?->id,
                'carpet_sqft' => (int) ($row['carpet'] ?: $type?->carpet_min_sqft), 'saleable_sqft' => (int) ($row['saleable'] ?: $type?->saleable_min_sqft), 'facing_id' => $type?->facing_id,
            ];
        }

        if ($errors) {
            return ['added' => 0, 'skipped' => 0, 'errors' => $errors];
        }

        return $this->addUnits->handle($project, $units, $actor) + ['errors' => []];
    }

    /** @return array<int, array<string, mixed>> keyed by the row number people see in Excel */
    private function read(UploadedFile $file): array
    {
        try {
            $sheet = Excel::toArray(new UnitSheet, $file)[0] ?? [];
        } catch (Throwable $exception) {
            report($exception);

            throw ValidationException::withMessages(['file' => "This file can't be read. Save it as .xlsx from the template and upload it again."]);
        }

        $headings = array_map(fn (mixed $heading) => mb_strtolower(trim((string) $heading)), array_shift($sheet) ?? []);
        $wanted = array_map(mb_strtolower(...), UnitTemplate::HEADINGS);

        if (array_slice($headings, 0, count($wanted)) !== array_values($wanted)) {
            throw ValidationException::withMessages(['file' => 'The first row must be: '.implode(', ', UnitTemplate::HEADINGS).'. Download the template and copy your units into it.']);
        }

        $rows = [];

        foreach ($sheet as $index => $cells) {
            $row = array_combine(array_keys(UnitTemplate::HEADINGS), array_map(fn (mixed $cell) => is_string($cell) ? trim($cell) : $cell, array_slice(array_pad(array_values($cells), count($wanted), null), 0, count($wanted))));

            if (array_filter($row, fn (mixed $value) => $value !== null && $value !== '')) {
                $rows[$index + 2] = $row;
            }
        }

        if ($rows === [] || count($rows) > self::MOST) {
            throw ValidationException::withMessages(['file' => $rows === [] ? 'The file has no units below the heading row' : 'The file has more than 2,000 units. Split it into smaller files.']);
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    private function problems(array $row, ?UnitConfiguration $type): array
    {
        $problems = Validator::make([
            'number' => (string) $row['number'], 'tower' => (string) $row['tower'], 'floor' => $row['floor'] ?? 0,
            'unit_configuration_id' => 1, 'carpet_sqft' => $row['carpet'] ?: 100, 'saleable_sqft' => $row['saleable'] ?: 20_000,
        ], array_diff_key(UnitRules::rules(), ['unit_configuration_id' => true]), UnitRules::messages())->errors()->all();

        if ($type === null) {
            $problems[] = $row['type'] ? "\"{$row['type']}\" is not a unit type of this project" : 'Fill in the unit type, such as 2 BHK';
        }

        if ($row['status'] && mb_strtolower((string) $row['status']) !== 'available') {
            $problems[] = 'Status can only be Available. Enter units already sold as bookings';
        }

        return array_values($problems);
    }

    /**
     * The type with that name; when two share a name, the one whose size range fits.
     *
     * @param  array<int, UnitConfiguration>  $types
     */
    private static function typeNamed(array $types, string $name, int $saleable): ?UnitConfiguration
    {
        $plain = fn (string $text) => (string) preg_replace('/[^a-z0-9]/', '', mb_strtolower($text));
        $named = array_values(array_filter($types, fn (UnitConfiguration $type) => $plain($type->name()) === $plain($name)));

        foreach ($named as $type) {
            if ($saleable >= $type->saleable_min_sqft && $saleable <= $type->saleable_max_sqft) {
                return $type;
            }
        }

        return $named[0] ?? null;
    }
}
