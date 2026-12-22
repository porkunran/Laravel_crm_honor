<?php

namespace App\Actions\Projects;

use App\Models\ProjectMedia;
use Illuminate\Support\Facades\DB;

class RemoveProjectMedia
{
    public function handle(ProjectMedia $media): void
    {
        DB::transaction(fn () => $media->delete());
    }
}
