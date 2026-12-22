<?php

namespace App\Http\Controllers;

use App\Actions\Projects\AddProjectMedia;
use App\Models\Project;
use App\Models\ProjectMedia;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Shows a project photo or brochure to people who are signed in. */
class ProjectMediaController
{
    public function __invoke(Project $project, ProjectMedia $media): StreamedResponse
    {
        Gate::authorize('view', $media);
        $disk = Storage::disk(AddProjectMedia::DISK);
        abort_unless($disk->exists($media->path), 404);

        return $disk->response($media->path, $media->original_name, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
