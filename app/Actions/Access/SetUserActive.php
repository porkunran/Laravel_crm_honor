<?php

namespace App\Actions\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SetUserActive
{
    public function handle(User $user, bool $active, User $actor): void
    {
        // An admin can't switch themselves off, so at least one active admin always remains.
        if (! $active && $user->is($actor)) {
            throw ValidationException::withMessages(['user' => 'You can\'t deactivate your own account. Ask another admin.']);
        }

        if (! $active && $team = $user->managedTeams()->first()) {
            throw ValidationException::withMessages(['user' => "{$user->name} manages {$team->name}. Choose a new manager for that team first."]);
        }

        DB::transaction(function () use ($user, $active) {
            $user->update(['is_active' => $active]);

            if (! $active) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }
        });
    }
}
