<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Blocks deactivated people at once, and holds admins and managers at 2FA set-up until it is done. */
class EnsureAccountIsReady
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->is_active) {
            Auth::guard('web')->logoutCurrentDevice();

            throw new AuthenticationException(redirectTo: route('login'));
        }

        if ($user->mustUseTwoFactor() && ! $user->hasEnabledTwoFactorAuthentication() && ! $request->routeIs('security')) {
            return redirect()->route('security');
        }

        return $next($request);
    }
}
