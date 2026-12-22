<?php

namespace App\Actions\Access;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;

/** For a lost phone: clears 2FA and signs the person out, so they set it up again at next sign-in. */
class ResetUserTwoFactor
{
    public function __construct(private readonly DisableTwoFactorAuthentication $disable) {}

    public function handle(User $user, User $actor): void
    {
        DB::transaction(function () use ($user, $actor) {
            ($this->disable)($user);

            DB::table('sessions')->where('user_id', $user->id)->delete();

            activity('users')->performedOn($user)->causedBy($actor)->event('two_factor_reset')->log('Reset two-step sign-in');
        });
    }
}
