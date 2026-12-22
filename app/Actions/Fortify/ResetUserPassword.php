<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Rules\PasswordRules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\ResetsUserPasswords;

/** Runs from the emailed link, both for a first password and a forgotten one. */
class ResetUserPassword implements ResetsUserPasswords
{
    /** @param  array<string, string>  $input */
    public function reset(User $user, array $input): void
    {
        $data = Validator::make($input, ['password' => PasswordRules::new()], PasswordRules::messages())->validate();

        DB::transaction(function () use ($user, $data) {
            $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();

            DB::table('sessions')->where('user_id', $user->id)->delete();

            activity('auth')->causedBy($user)->performedOn($user)->event('password_reset')->log('Set a new password from an emailed link');
        });
    }
}
