<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The column choices last used for files with the same headings.
 *
 * @property int $id
 * @property array<string, array<string, int|null>> $mapping
 */
#[Fillable(['kind', 'signature', 'mapping', 'user_id'])]
class ImportMapping extends Model
{
    protected function casts(): array
    {
        return [
            'mapping' => 'array',
        ];
    }
}
