<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Events\Dispatcher;

class RecordAuthentication
{
    public const ALERTS_WAITING = 'alerts_waiting';

    public function login(Login $event): void
    {
        if ($event->user instanceof User) {
            session()->put(self::ALERTS_WAITING, $event->user->unreadNotifications()->count());
            $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            activity('auth')->causedBy($event->user)->event('login')->log('Signed in');
        }
    }

    public function logout(Logout $event): void
    {
        if ($event->user instanceof User) {
            activity('auth')->causedBy($event->user)->event('logout')->log('Signed out');
        }
    }

    public function failed(Failed $event): void
    {
        activity('auth')->event('login_failed')
            ->withProperties(['email' => mb_substr((string) ($event->credentials['email'] ?? ''), 0, 255)])
            ->log('Sign-in failed');
    }

    public function lockout(Lockout $event): void
    {
        activity('auth')->event('lockout')
            ->withProperties(['email' => mb_substr((string) $event->request->input('email'), 0, 255)])
            ->log('Sign-in blocked after too many tries');
    }

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [Login::class => 'login', Logout::class => 'logout', Failed::class => 'failed', Lockout::class => 'lockout'];
    }
}
