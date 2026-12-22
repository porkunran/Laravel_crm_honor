<?php

namespace App\Imports;

use Maatwebsite\Excel\Concerns\ToArray;

/** Reads the first sheet as plain rows; App\Actions\Inventory\ImportUnits checks and saves them. */
class UnitSheet implements ToArray
{
    public function array(array $array): void {}
}
