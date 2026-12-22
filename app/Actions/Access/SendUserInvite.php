<?php

namespace App\Actions\Access;

use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

class SendUserInvite
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $user->notify((new UserInvited(Password::createToken($user)))->afterCommit());

            activity('users')->performedOn($user)->event('invited')->log('Sent an invitation email');
        });
    }
}
