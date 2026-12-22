<?php

use Laravel\Fortify\Features;

return [
    'guard' => 'web',
    'middleware' => ['web'],
    'auth_middleware' => 'auth',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'views' => true,
    'home' => '/',
    'prefix' => '',
    'domain' => null,
    'lowercase_usernames' => true,

    // A null login limiter uses Fortify's own: 5 tries a minute per email and IP.
    'limiters' => [
        'login' => null,
        'two-factor' => 'two-factor',
    ],

    // People are added by an admin, so there is no registration. Passwords and 2FA are
    // managed on the Security screen through Livewire.
    'features' => [
        Features::resetPasswords(),
        Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => true]),
    ],
];
