<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

/** One sheet of plain text: mobiles keep their digits and nothing runs as a formula. */
class TextSheet extends StringValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithTitle
{
    /** @param  list<list<string>>  $rows */
    public function __construct(private readonly string $title, private readonly array $rows) {}

    public function title(): string
    {
        return $this->title;
    }

    public function array(): array
    {
        return $this->rows;
    }
}
