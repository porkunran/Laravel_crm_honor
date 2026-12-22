<?php

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Price history is only ever added to. */
class PriceListPolicy extends ProjectRecordPolicy
{
    public function update(User $actor, Model $record): bool
    {
        return false;
    }

    public function delete(User $actor, Model $record): bool
    {
        return false;
    }
}
