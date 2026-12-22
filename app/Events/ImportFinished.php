<?php

namespace App\Events;

use App\Models\Import;

/** Every row of an import has been worked through. */
final readonly class ImportFinished
{
    public function __construct(public Import $import) {}
}
