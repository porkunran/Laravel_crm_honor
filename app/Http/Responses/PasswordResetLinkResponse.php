<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;

/** Answers an unknown email exactly like a known one, so nobody can find out who has an account. */
class PasswordResetLinkResponse implements FailedPasswordResetLinkRequestResponse
{
    public function toResponse($request): RedirectResponse
    {
        return back()->with('status', trans('passwords.sent'));
    }
}
