<?php

namespace App\Actions\Imports;

use App\Enums\ImportStatus;
use App\Jobs\ProcessImport;
use App\Models\Import;

/** Goes on with an import that stopped halfway. Rows already done are not touched. */
class ContinueImport
{
    public function handle(Import $import): void
    {
        if (Import::query()->whereKey($import->id)->where('status', ImportStatus::Failed)->update(['status' => ImportStatus::Running, 'problem' => null, 'finished_at' => null])) {
            ProcessImport::dispatch($import->id);
        }
    }
}
