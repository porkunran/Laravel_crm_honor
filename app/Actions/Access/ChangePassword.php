<?php

namespace App\Actions\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ChangePassword
{
    /** Signs the person out everywhere except the session they are using. */
    public function handle(User $user, string $password, string $currentSessionId): void
    {
        DB::transaction(function () use ($user, $password, $currentSessionId) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

            DB::table('sessions')->where('user_id', $user->id)->where('id', '!=', $currentSessionId)->delete();

            activity('auth')->causedBy($user)->performedOn($user)->event('password_changed')->log('Changed their password');
        });
    }
}
