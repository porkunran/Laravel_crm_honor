<?php

namespace App\Http\Controllers;

use App\Exports\UnitTemplate;
use App\Models\Project;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class UnitTemplateController
{
    public function __invoke(Project $project): BinaryFileResponse
    {
        Gate::authorize('update', $project);

        return Excel::download(new UnitTemplate($project), 'units-'.Str::slug($project->name).'.xlsx');
    }
}
