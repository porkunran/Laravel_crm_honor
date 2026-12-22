<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Another name a portal or form uses for a project.
 *
 * @property int $id
 * @property int $project_id
 * @property string $alias
 * @property string $alias_key
 * @property-read Project $project
 */
#[Fillable(['project_id', 'alias', 'alias_key'])]
class ProjectAlias extends Model
{
    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }
}
