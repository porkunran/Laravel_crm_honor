<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Browser');
pest()->extend(TestCase::class)->in('Unit');

function admin(): User
{
    return User::factory()->admin()->create();
}

function manager(): User
{
    return User::factory()->manager()->create();
}

function executive(): User
{
    return User::factory()->executive()->create();
}

/** The current code an authenticator app would show for this person. */
function oneTimeCode(User $user): string
{
    $google = new Google2FA;

    return $google->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->two_factor_secret));
}
