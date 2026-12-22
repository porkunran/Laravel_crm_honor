<?php

namespace App\Exports;

use App\Domain\Imports\ImportColumns;
use App\Enums\ImportRowStatus;
use App\Models\Import;
use App\Models\ImportRow;
use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** The rows that didn't come in, with the reason, ready to be corrected and uploaded again. */
class ErrorRows implements Export, WithMultipleSheets
{
    public function __construct(private readonly Import $import) {}

    /** @return list<TextSheet> */
    public function sheets(): array
    {
        $rows = $this->import->rows()->whereIn('status', [ImportRowStatus::Error, ImportRowStatus::Failed])->orderBy('row_number')->get()->groupBy('sheet');
        $sheets = [];

        foreach (ImportColumns::sheets($this->import->kind) as $key => $sheet) {
            $fields = array_keys($sheet['columns']);
            $sheets[] = new TextSheet($sheet['title'], [
                [...array_column($sheet['columns'], 'label'), 'Error', 'Row in your file'],
                ...array_values(($rows[$key] ?? collect())->map(fn (ImportRow $row) => [
                    ...array_map(fn (string $field) => $row->data[$field] ?? '', $fields),
                    $row->problems ? implode('; ', array_map(fn (array $problem) => $sheet['columns'][$problem['field']]['label'].': '.$problem['message'], $row->problems)) : (string) $row->result,
                    (string) $row->row_number,
                ])->all()),
            ]);
        }

        return $sheets;
    }
}
