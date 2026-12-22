<?php

namespace App\Exports;

use App\Models\Project;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;

/** The Excel file to fill in with units: the headings and one example row for this project. */
class UnitTemplate implements FromArray, ShouldAutoSize, WithHeadings
{
    public const HEADINGS = ['tower' => 'Tower', 'number' => 'Unit no', 'floor' => 'Floor', 'type' => 'Unit type', 'saleable' => 'Saleable sq ft', 'carpet' => 'Carpet sq ft', 'status' => 'Status'];

    public function __construct(private readonly Project $project) {}

    public function headings(): array
    {
        return array_values(self::HEADINGS);
    }

    public function array(): array
    {
        $rows = [];

        foreach ($this->project->configurations()->with('propertyType')->get() as $index => $type) {
            $rows[] = ['A', 'A10'.($index + 1), 1, $type->name(), $type->saleable_min_sqft, $type->carpet_min_sqft, 'Available'];
        }

        return $rows;
    }
}
