<?php

namespace App\Actions\Imports;

use App\Domain\Imports\HistoryRows;
use App\Domain\Imports\ImportColumns;
use App\Domain\Imports\LeadRows;
use App\Domain\Imports\OldNames;
use App\Domain\Imports\ProjectRows;
use App\Domain\Imports\RowCheck;
use App\Domain\Imports\WorkbookReader;
use App\Domain\Support\MasterData;
use App\Domain\Support\WorkingHours;
use App\Enums\ImportKind;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Models\Import;
use App\Models\ImportMapping;
use App\Models\ImportRow;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Reads every row with the chosen columns and checks it. Nothing is added to the CRM yet. */
class CheckImport
{
    public function __construct(private readonly WorkbookReader $reader, private readonly WorkingHours $hours, private readonly MasterData $masterData) {}

    /**
     * @param  array<string, array<string, int|null>>  $mapping  column number for each field, by sheet
     * @param  array<string, array<int|string, mixed>>  $oldNames  what the names of the old CRM are here, by list and name key
     */
    public function handle(Import $import, array $mapping, User $actor, array $oldNames = []): void
    {
        $sheets = $this->reader->read($import->kind, Storage::path((string) $import->path));
        $mapping = $this->validMapping($import, $sheets, $mapping);
        $import->old_names = $import->kind === ImportKind::History ? $oldNames : null;
        $check = $this->checker($import);
        $signature = StartImport::signature($sheets);

        DB::transaction(function () use ($import, $mapping, $sheets, $check, $signature, $actor, $oldNames) {
            $import = $this->lock($import);
            $import->rows()->delete();
            $seen = [];

            // Saved in parts: thousands of checked rows at once need more memory than shared hosting gives.
            foreach ($sheets as $sheet => $content) {
                $ordered = $import->kind === ImportKind::History ? $this->newestFirst($content['rows'], $mapping[$sheet]['enquired_on']) : $content['rows'];

                foreach (array_chunk($ordered, 250, preserve_keys: true) as $chunk) {
                    $rows = [];

                    foreach ($chunk as $number => $cells) {
                        $data = array_map(fn (?int $column) => $column === null ? '' : ($cells[$column] ?? ''), $mapping[$sheet]);
                        $rows[] = $this->values($check($sheet, $data), $sheet, $seen) + ['import_id' => $import->id, 'sheet' => $sheet, 'row_number' => $number, 'data' => json_encode($data), 'created_at' => now(), 'updated_at' => now()];
                    }

                    ImportRow::insert($rows);
                }
            }

            $import->update(['mapping' => $mapping, 'old_names' => $import->kind === ImportKind::History ? $oldNames : null, 'status' => ImportStatus::Preview]);
            ImportMapping::query()->updateOrCreate(['kind' => $import->kind->value, 'signature' => $signature], ['mapping' => $mapping, 'old_names' => $oldNames ?: null, 'user_id' => $actor->id]);
        });
    }

    /**
     * The names of the old CRM in this file that somebody has to match before its rows can be checked.
     *
     * @param  array<string, array<string, int|null>>  $mapping
     * @return array<string, list<array{name: string, rows: int, choice: array<string, int|string>}>>
     */
    public function names(Import $import, array $mapping): array
    {
        $sheets = $this->reader->read($import->kind, Storage::path((string) $import->path));
        $mapping = $this->validMapping($import, $sheets, $mapping);

        return (new OldNames($import->user, $this->masterData, $this->remembered($import)))->toDecide($sheets['leads']['rows'], $mapping['leads']);
    }

    /** @return array<string, array<int|string, mixed>> what was chosen for this file, or for the last one */
    public function remembered(Import $import): array
    {
        return $import->old_names ?? ImportMapping::query()->where('kind', $import->kind->value)->whereNotNull('old_names')->latest('updated_at')->latest('id')->first()->old_names ?? [];
    }

    /**
     * Corrects cells of one row. In a project workbook that can also put right the rows that depend on it, so all are checked again.
     *
     * @param  array<string, string>  $values  by column
     */
    public function fix(ImportRow $row, array $values): void
    {
        DB::transaction(function () use ($row, $values) {
            $import = $this->lock($row->import);
            $row = $import->rows()->lockForUpdate()->findOrFail($row->id);
            $fields = ImportColumns::sheets($import->kind)[$row->sheet]['columns'];
            $row->update(['data' => array_map(fn (mixed $value) => trim(mb_substr((string) $value, 0, 5000)), array_intersect_key($values, $fields)) + ($row->data ?? [])]);

            $check = $this->checker($import);
            $seen = [];

            foreach ($import->kind === ImportKind::Projects ? $import->rows()->orderBy('id')->get() : [$row] as $each) {
                $each->update($this->values($check($each->sheet, $each->data ?? []), $each->sheet, $seen, encode: false));
            }
        });
    }

    /** @return callable(string, array<string, string>): RowCheck */
    private function checker(Import $import): callable
    {
        if ($import->kind === ImportKind::Leads) {
            $leads = new LeadRows($import->user, $this->hours);

            return fn (string $sheet, array $data) => $leads->check($data);
        }

        if ($import->kind === ImportKind::History) {
            $history = new HistoryRows($import->user, $this->hours, $this->masterData, $import->old_names ?? []);

            return fn (string $sheet, array $data) => $history->check($data);
        }

        return (new ProjectRows($this->masterData))->check(...);
    }

    /**
     * @param  array<string, true>  $seen
     * @return array{status: ImportRowStatus|string, problems: mixed, match_key: string|null, is_existing: bool}
     */
    private function values(RowCheck $check, string $sheet, array &$seen, bool $encode = true): array
    {
        $same = $check->sameKey ?? $check->matchKey;
        $key = $same ? "{$sheet}|{$same}" : null;
        $repeats = $key !== null && isset($seen[$key]);

        if ($key !== null) {
            $seen[$key] = true;
        }

        $status = $check->problems ? ImportRowStatus::Error : ImportRowStatus::Ready;

        return [
            'status' => $encode ? $status->value : $status,
            'problems' => $check->problems ? ($encode ? json_encode($check->problems) : $check->problems) : null,
            'match_key' => $check->matchKey ? mb_substr($check->matchKey, 0, 190) : null,
            'is_existing' => $check->isExisting || $repeats,
        ];
    }

    /**
     * When a customer has two open leads for a project, the newest stays the lead and the older one joins it.
     *
     * @param  array<int, list<string>>  $rows
     * @return array<int, list<string>>
     */
    private function newestFirst(array $rows, ?int $column): array
    {
        $dates = array_map(fn (array $cells) => RowCheck::date($cells[$column] ?? '')->timestamp ?? 0, $rows);
        arsort($dates);

        return array_replace($dates, $rows);
    }

    private function lock(Import $import): Import
    {
        $import = Import::query()->lockForUpdate()->findOrFail($import->id);

        if (! in_array($import->status, [ImportStatus::Mapping, ImportStatus::Preview], true)) {
            throw ValidationException::withMessages(['import' => 'This import has already started, so its rows can\'t be changed']);
        }

        return $import;
    }

    /**
     * @param  array<string, array{headings: list<string>, rows: array<int, list<string>>}>  $sheets
     * @param  array<string, array<string, int|null>>  $mapping
     * @return array<string, array<string, int|null>>
     */
    private function validMapping(Import $import, array $sheets, array $mapping): array
    {
        $clean = [];
        $errors = [];

        foreach ($sheets as $sheet => $content) {
            foreach (ImportColumns::sheets($import->kind)[$sheet]['columns'] as $field => $column) {
                $chosen = $mapping[$sheet][$field] ?? null;
                $clean[$sheet][$field] = $chosen !== null && isset($content['headings'][$chosen]) ? $chosen : null;

                if ($column['required'] && $clean[$sheet][$field] === null && $content['rows']) {
                    $errors["mapping.{$sheet}.{$field}"] = "Choose the column with the {$column['label']}";
                }
            }
        }

        return $errors ? throw ValidationException::withMessages($errors) : $clean;
    }
}
