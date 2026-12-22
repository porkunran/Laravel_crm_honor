<?php

namespace App\Livewire\Access;

use App\Actions\Access\ChangePassword;
use App\Actions\Access\ChangeTheme;
use App\Enums\Theme;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\User;
use App\Rules\PasswordRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Laravel\Fortify\Fortify;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Every action here works on the signed-in person's own account only. */
#[Title('Security and theme')]
class Security extends Component
{
    use WithFormFeedback;

    public string $theme = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** Password typed to unlock a change to two-step sign-in. */
    public string $two_factor_password = '';

    public string $code = '';

    protected bool $revealCodes = false;

    public function mount(): void
    {
        $this->theme = $this->user()->theme->value;
    }

    public function updatedTheme(string $value, ChangeTheme $action): void
    {
        $theme = Theme::tryFrom($value) ?? Theme::System;

        $action->handle($this->user(), $theme);
        $this->dispatch('theme-changed', theme: $theme->value);
    }

    public function changePassword(ChangePassword $action): void
    {
        $this->submit(function () use ($action) {
            $this->confirmPassword('current_password');
            $data = $this->validate(['password' => PasswordRules::new()], PasswordRules::messages());

            $action->handle($this->user(), $data['password'], session()->getId());
        });

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->notify('Password changed. Other devices are signed out.');
    }

    public function startTwoFactor(EnableTwoFactorAuthentication $enable): void
    {
        $this->confirmPassword('two_factor_password');

        if (! $this->user()->hasEnabledTwoFactorAuthentication()) {
            $enable($this->user(), true);
        }

        $this->reset('two_factor_password', 'code');
    }

    public function confirmTwoFactor(ConfirmTwoFactorAuthentication $confirm): void
    {
        $this->throttle('two-factor-confirm', 'code');

        try {
            $confirm($this->user(), preg_replace('/\s+/', '', $this->code));
        } catch (ValidationException) {
            throw ValidationException::withMessages(['code' => __('The provided two factor authentication code was invalid.')]);
        }

        activity('auth')->causedBy($this->user())->performedOn($this->user())->event('two_factor_enabled')->log('Turned on two-step sign-in');

        $this->reset('code');
        $this->revealCodes = true;
        $this->notify('Two-step sign-in is on');
    }

    public function newRecoveryCodes(GenerateNewRecoveryCodes $generate): void
    {
        $this->confirmPassword('two_factor_password');
        abort_unless($this->user()->hasEnabledTwoFactorAuthentication(), 403);

        $generate($this->user());
        activity('auth')->causedBy($this->user())->performedOn($this->user())->event('recovery_codes')->log('Made new recovery codes');

        $this->reset('two_factor_password');
        $this->revealCodes = true;
    }

    public function turnOffTwoFactor(DisableTwoFactorAuthentication $disable): void
    {
        abort_if($this->user()->mustUseTwoFactor(), 403);
        $this->confirmPassword('two_factor_password');

        $disable($this->user());
        activity('auth')->causedBy($this->user())->performedOn($this->user())->event('two_factor_disabled')->log('Turned off two-step sign-in');

        $this->reset('two_factor_password');
        $this->notify('Two-step sign-in is off');
    }

    public function render(): View
    {
        $user = $this->user();
        $on = $user->hasEnabledTwoFactorAuthentication();
        $settingUp = ! $on && $user->two_factor_secret !== null;

        return view('livewire.access.security', [
            'required' => $user->mustUseTwoFactor(),
            'on' => $on,
            'settingUp' => $settingUp,
            'qrCode' => $settingUp ? $user->twoFactorQrCodeSvg() : null,
            'secretKey' => $settingUp ? Fortify::currentEncrypter()->decrypt($user->two_factor_secret) : null,
            'recoveryCodes' => $on && $this->revealCodes ? $user->recoveryCodes() : [],
            'themes' => Theme::cases(),
        ]);
    }

    private function confirmPassword(string $field): void
    {
        $this->throttle('confirm-password', $field);

        if (! Hash::check($this->{$field}, $this->user()->password)) {
            throw ValidationException::withMessages([$field => __('auth.password')]);
        }

        RateLimiter::clear("confirm-password:{$this->user()->id}");
    }

    private function throttle(string $name, string $field): void
    {
        $this->resetValidation($field);
        $key = "{$name}:{$this->user()->id}";

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([$field => __('auth.throttle', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        RateLimiter::hit($key);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
