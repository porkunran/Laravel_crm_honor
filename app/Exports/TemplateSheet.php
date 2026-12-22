<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;

/** An empty sheet with our headings, and a dropdown in every column that has a list. */
class TemplateSheet extends TextSheet implements WithEvents
{
    /**
     * @param  list<string>  $headings
     * @param  array<int, string>  $lists  the cells of the Lists sheet to choose from, by column number from 0
     */
    public function __construct(string $title, private readonly array $headings, private readonly array $lists)
    {
        parent::__construct($title, [$headings]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $last = Coordinate::stringFromColumnIndex(count($this->headings));
            $sheet->getStyle("A1:{$last}1")->getFont()->setBold(true);
            // Whole columns as text (cell by cell would need far more memory), so Excel leaves dates and mobiles the way they are typed.
            $sheet->getStyle("A:{$last}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->freezePane('A2');

            foreach ($this->lists as $column => $cells) {
                $letter = Coordinate::stringFromColumnIndex($column + 1);
                $rule = (new DataValidation)->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_INFORMATION)
                    ->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)->setErrorTitle('Not in the list')->setError('Choose a name from the list, or the row will need fixing.')->setFormula1($cells);
                $sheet->setDataValidation("{$letter}2:{$letter}2000", $rule);
            }
        }];
    }
}
