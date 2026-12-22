<?php

use App\Models\AuditEntry;
use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

test('an executive signs in and lands on Home', function () {
    $user = executive();

    $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'password'])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
    $this->get('/')->assertOk()->assertSee('Your account is ready');

    expect($user->fresh()->last_login_at)->not->toBeNull()
        ->and(AuditEntry::where('event', 'login')->where('causer_id', $user->id)->exists())->toBeTrue();
});

test('a wrong password is refused, recorded, and does not say which part was wrong', function () {
    $user = executive();

    $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'nope'])->assertSessionHasErrors('email');
    $wrongPassword = session('errors')->first('email');
    $this->from('/login')->post('/login', ['email' => 'nobody@example.com', 'password' => 'nope'])->assertSessionHasErrors('email');

    expect(session('errors')->first('email'))->toBe($wrongPassword)
        ->and(AuditEntry::where('event', 'login_failed')->count())->toBe(2);
    $this->assertGuest();
});

test('a deactivated person cannot sign in', function () {
    $user = User::factory()->executive()->inactive()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
    $this->assertGuest();
});

test('sign-in is blocked after five wrong tries', function () {
    $user = executive();
    foreach (range(1, 5) as $ignored) {
        $this->post('/login', ['email' => $user->email, 'password' => 'nope']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->assertGuest();
});

test('two-step sign-in asks for a code', function () {
    $user = admin();

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->get('/two-factor-challenge')->assertOk();

    $this->post('/two-factor-challenge', ['code' => '000000'])
        ->assertSessionHasErrors(['code' => "That code didn't work. Enter the newest code from your authenticator app."]);
    $this->assertGuest();

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['code' => oneTimeCode($user)])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);
});

test('a recovery code works once', function () {
    $user = manager();
    $code = $user->recoveryCodes()[0];

    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    $this->post('/two-factor-challenge', ['recovery_code' => $code])->assertRedirect('/');
    $this->assertAuthenticatedAs($user);

    expect($user->fresh()->recoveryCodes())->not->toContain($code);
});

test('forgot password answers the same for known and unknown emails', function () {
    Notification::fake();
    $user = executive();

    $this->from('/forgot-password')->post('/forgot-password', ['email' => $user->email])->assertSessionHasNoErrors();
    $known = session('status');
    $this->from('/forgot-password')->post('/forgot-password', ['email' => 'nobody@example.com'])->assertSessionHasNoErrors();

    expect(session('status'))->toBe($known);
    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});

test('an emailed link sets a new password that meets the rules', function () {
    $user = executive();
    $token = Password::createToken($user);
    $input = ['token' => $token, 'email' => $user->email];

    $this->get("/reset-password/{$token}?email={$user->email}")->assertOk();
    $this->post('/reset-password', [...$input, 'password' => 'short', 'password_confirmation' => 'short'])
        ->assertSessionHasErrors(['password' => 'Use at least 10 characters with letters and numbers']);
    $this->post('/reset-password', [...$input, 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])->assertSessionHasNoErrors();

    expect(Hash::check('correct-horse-9', $user->fresh()->password))->toBeTrue();
});

test('the invitation email links to the password page', function () {
    $user = executive();
    $mail = (new UserInvited('abc'))->toMail($user);

    expect($mail->actionUrl)->toContain('/reset-password/abc')->and($mail->subject)->toBe('Your Honour Housing CRM account');
});

test('guest pages render', function (string $path) {
    $this->get($path)->assertOk();
})->with(['/login', '/forgot-password']);
