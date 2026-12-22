<?php

namespace App\Http\Middleware;

use App\Domain\Support\Settings;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs people out after a period without real activity. Livewire polling keeps the
 * framework session alive, so polls are recognised here and never count as activity.
 */
class EnforceIdleTimeout
{
    public const SESSION_KEY = 'last_user_action_at';

    public function __construct(private readonly Settings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $lastAction = $request->session()->get(self::SESSION_KEY);
        $limit = $this->settings->integer('security.idle_minutes') * 60;

        if ($lastAction !== null && now()->getTimestamp() - $lastAction >= $limit) {
            activity('auth')->causedBy(Auth::user())->event('idle_timeout')->log('Signed out after inactivity');

            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('status', 'You were signed out because there was no activity. Sign in again.');

            throw new AuthenticationException(redirectTo: route('login'));
        }

        if ($lastAction === null || ! $this->isBackgroundPoll($request)) {
            $request->session()->put(self::SESSION_KEY, now()->getTimestamp());
        }

        return $next($request);
    }

    private function isBackgroundPoll(Request $request): bool
    {
        if (! $request->hasHeader('X-Livewire')) {
            return false;
        }

        $calls = Arr::flatten(array_filter((array) $request->json('components.*.calls'), is_array(...)), 1);

        return $calls !== [] && collect($calls)->every(fn (mixed $call) => data_get($call, 'metadata.type') === 'poll');
    }
}
