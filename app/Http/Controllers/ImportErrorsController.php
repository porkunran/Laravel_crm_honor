<?php

namespace App\Http\Controllers;

use App\Enums\ImportRowStatus;
use App\Exports\ErrorRows;
use App\Models\Import;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** The rows with errors as Excel. They hold customer details, so every download is logged. */
class ImportErrorsController
{
    public function __invoke(Request $request, Import $import): BinaryFileResponse
    {
        Gate::authorize('view', $import);

        $rows = $import->rows()->whereIn('status', [ImportRowStatus::Error, ImportRowStatus::Failed])->count();
        activity('imports')->performedOn($import)->causedBy($request->user())->event('exported')->withProperties(['attributes' => ['file' => $import->original_name, 'rows' => $rows]])->log('Downloaded the error rows of an import');

        return Excel::download(new ErrorRows($import), 'errors-'.Str::slug(pathinfo($import->original_name, PATHINFO_FILENAME)).'.xlsx');
    }
}
