<?php

namespace App\Actions\Access;

use App\Enums\Theme;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ChangeTheme
{
    public function handle(User $user, Theme $theme): void
    {
        DB::transaction(fn () => $user->update(['theme' => $theme]));
    }
}
