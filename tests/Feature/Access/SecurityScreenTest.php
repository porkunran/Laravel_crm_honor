<?php

use App\Enums\Theme;
use App\Livewire\Access\Security;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

test('two-step sign-in is set up with a code from the app', function () {
    $user = User::factory()->admin()->withoutTwoFactor()->create();
    $screen = Livewire::actingAs($user)->test(Security::class)
        ->set('two_factor_password', 'wrong')->call('startTwoFactor')->assertHasErrors('two_factor_password')
        ->set('two_factor_password', 'password')->call('startTwoFactor')->assertHasNoErrors()->assertSee('Scan this code');

    $screen->set('code', '000000')->call('confirmTwoFactor')->assertHasErrors('code');
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();

    $screen->set('code', oneTimeCode($user->fresh()))->call('confirmTwoFactor')->assertHasNoErrors()
        ->assertSee($user->fresh()->recoveryCodes()[0]);
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();
});

test('recovery codes are shown only when they are new', function () {
    $user = manager();
    $old = $user->recoveryCodes()[0];

    Livewire::actingAs($user)->test(Security::class)->assertDontSee($old)
        ->set('two_factor_password', 'password')->call('newRecoveryCodes')
        ->assertSee($user->fresh()->recoveryCodes()[0]);

    expect($user->fresh()->recoveryCodes())->not->toContain($old);
});

test('managers cannot turn two-step sign-in off, executives can', function () {
    $manager = manager();
    Livewire::actingAs($manager)->test(Security::class)->set('two_factor_password', 'password')->call('turnOffTwoFactor')->assertForbidden();
    expect($manager->fresh()->hasEnabledTwoFactorAuthentication())->toBeTrue();

    $executive = User::factory()->executive()->withTwoFactor()->create();
    Livewire::actingAs($executive)->test(Security::class)->set('two_factor_password', 'password')->call('turnOffTwoFactor')->assertHasNoErrors();
    expect($executive->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
});

test('changing the password signs out other devices', function () {
    $user = executive();
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);

    Livewire::actingAs($user)->test(Security::class)
        ->set(['current_password' => 'wrong', 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])
        ->call('changePassword')->assertHasErrors('current_password')
        ->set('current_password', 'password')->call('changePassword')->assertHasNoErrors()->assertDispatched('snackbar');

    expect(Hash::check('correct-horse-9', $user->fresh()->password))->toBeTrue()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
});

test('password guesses are limited', function () {
    $screen = Livewire::actingAs(executive())->test(Security::class);
    foreach (range(1, 5) as $ignored) {
        $screen->set('two_factor_password', 'wrong')->call('startTwoFactor');
    }

    $screen->set('two_factor_password', 'password')->call('startTwoFactor')->assertHasErrors('two_factor_password');
});

test('the theme is saved to the account', function () {
    $user = executive();

    Livewire::actingAs($user)->test(Security::class)->set('theme', 'dark')->assertDispatched('theme-changed', theme: 'dark');
    expect($user->fresh()->theme)->toBe(Theme::Dark);
    $this->actingAs($user->fresh())->get('/')->assertSee('data-theme="dark"', false);
});
