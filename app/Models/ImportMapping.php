<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * The column choices last used for files with the same headings.
 *
 * @property int $id
 * @property array<string, array<string, int|null>> $mapping
 * @property array<string, array<int|string, mixed>>|null $old_names
 */
#[Fillable(['kind', 'signature', 'mapping', 'old_names', 'user_id'])]
class ImportMapping extends Model
{
    protected function casts(): array
    {
        return [
            'mapping' => 'array',
            'old_names' => 'array',
        ];
    }
}
