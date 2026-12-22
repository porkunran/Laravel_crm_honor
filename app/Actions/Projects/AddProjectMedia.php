<?php

namespace App\Actions\Projects;

use App\Enums\MediaKind;
use App\Models\Project;
use App\Models\ProjectMedia;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Adds a photo, or replaces the brochure. Files go to the private disk. */
class AddProjectMedia
{
    public const DISK = 'local';

    public function handle(Project $project, MediaKind $kind, UploadedFile $file, User $actor): ProjectMedia
    {
        $path = (string) $file->store("projects/{$project->id}", self::DISK);

        try {
            return DB::transaction(function () use ($project, $kind, $file, $path, $actor) {
                if ($kind === MediaKind::Brochure) {
                    $project->media()->where('kind', $kind)->get()->each->delete();
                }

                return ProjectMedia::create([
                    'project_id' => $project->id, 'kind' => $kind, 'path' => $path, 'original_name' => mb_substr($file->getClientOriginalName(), -200),
                    'mime' => (string) $file->getMimeType(), 'size' => (int) $file->getSize(), 'uploaded_by' => $actor->id,
                ]);
            });
        } catch (Throwable $exception) {
            Storage::disk(self::DISK)->delete($path);

            throw $exception;
        }
    }
}
