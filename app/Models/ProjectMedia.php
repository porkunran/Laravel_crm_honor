<?php

namespace App\Models;

use App\Enums\MediaKind;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A photo or the brochure of a project, kept on the private disk and served to signed-in people.
 *
 * @property int $id
 * @property int $project_id
 * @property MediaKind $kind
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size
 * @property-read Project $project
 */
#[Fillable(['project_id', 'kind', 'path', 'original_name', 'mime', 'size', 'uploaded_by'])]
class ProjectMedia extends Model
{
    use SoftDeletes;

    protected $table = 'project_media';

    protected function casts(): array
    {
        return ['kind' => MediaKind::class];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
