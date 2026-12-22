<?php

namespace App\Actions\Imports;

use App\Enums\DuplicateChoice;
use App\Enums\ImportKind;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Jobs\ProcessImport;
use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Starts adding the rows that are ready, in the background. Rows with errors stay behind. */
class RunImport
{
    /** @param  bool  $startsTimer  the leads are new enquiries, so the first-response clock and the usual alerts apply to each */
    public function handle(Import $import, DuplicateChoice $duplicates, User $actor, bool $startsTimer = false): void
    {
        DB::transaction(function () use ($import, $duplicates, $actor, $startsTimer) {
            $import = Import::query()->lockForUpdate()->findOrFail($import->id);

            if ($import->status !== ImportStatus::Preview) {
                throw ValidationException::withMessages(['import' => 'This import has already started']);
            }

            if (! array_key_exists($duplicates->value, DuplicateChoice::choices($import->kind))) {
                throw ValidationException::withMessages(['duplicates' => 'Choose what to do with the ones we already have']);
            }

            $ready = $import->rows()->where('status', ImportRowStatus::Ready)->count();

            if ($ready === 0) {
                throw ValidationException::withMessages(['import' => 'No row is ready. Fix the errors first, or upload a corrected file.']);
            }

            $import->update(['status' => ImportStatus::Running, 'duplicates' => $duplicates, 'starts_timer' => $startsTimer && $import->kind === ImportKind::Leads, 'started_at' => now()]);
            activity('imports')->performedOn($import)->causedBy($actor)->event('imported')->withProperties(['attributes' => ['file' => $import->original_name, 'rows' => $ready, 'first_call_timer' => $import->starts_timer]])->log("Import started: {$import->kind->label()}");
        });

        ProcessImport::dispatch($import->id);
    }
}
