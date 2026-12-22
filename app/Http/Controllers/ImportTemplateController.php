<?php

namespace App\Http\Controllers;

use App\Domain\Support\MasterData;
use App\Enums\ImportKind;
use App\Exports\ImportTemplate;
use App\Models\Import;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ImportTemplateController
{
    public function __invoke(Request $request, ImportKind $kind, MasterData $masterData): BinaryFileResponse
    {
        Gate::authorize('create', [Import::class, $kind]);

        /** @var User $actor */
        $actor = $request->user();

        return Excel::download(new ImportTemplate($kind, $actor, $masterData), "{$kind->value}-template.xlsx");
    }
}
