<?php

namespace App\Policies;

use App\Models\ImportRow;
use App\Models\User;

/** A row follows its import. */
class ImportRowPolicy
{
    public function view(User $actor, ImportRow $row): bool
    {
        return $actor->can('view', $row->import);
    }

    public function update(User $actor, ImportRow $row): bool
    {
        return $actor->can('update', $row->import);
    }
}
