<?php

use App\Actions\Settings\UpdateSettings;
use App\Models\AuditEntry;
use App\Models\User;
use Illuminate\Support\Facades\Route;

test('guests are sent to sign in', function (string $path) {
    $this->get($path)->assertRedirect('/login');
})->with(['/', '/people', '/teams', '/settings', '/settings/lists', '/settings/locations', '/settings/audit', '/security', '/styleguide', '/session']);

test('admins and managers must set up two-step sign-in first', function (string $role) {
    $user = User::factory()->{$role}()->withoutTwoFactor()->create();

    $this->actingAs($user)->get('/')->assertRedirect('/security');
    $this->get('/people')->assertRedirect('/security');
    $this->get('/security')->assertOk()->assertSee('Your role needs two-step sign-in');
})->with(['admin', 'manager']);

test('an executive may use the CRM without two-step sign-in', function () {
    $this->actingAs(executive())->get('/')->assertOk();
});

test('someone deactivated while signed in is stopped at the next request', function () {
    $user = executive();
    $this->actingAs($user)->get('/')->assertOk();

    $user->update(['is_active' => false]);

    $this->get('/')->assertRedirect('/login');
    $this->assertGuest();
});

test('30 minutes without activity ends the session', function () {
    $this->actingAs(executive())->get('/')->assertOk();

    $this->travel(29)->minutes();
    $this->get('/')->assertOk();

    $this->travel(31)->minutes();
    $this->get('/')->assertRedirect('/login');
    $this->assertGuest();
    expect(AuditEntry::where('event', 'idle_timeout')->exists())->toBeTrue();
});

test('polling does not count as activity, a click does', function (string $type, bool $signedIn) {
    Route::middleware('web')->post('/idle-probe', fn () => 'ok');
    $this->actingAs(executive())->withHeader('X-Livewire', '1');
    $payload = ['components' => [['calls' => [['method' => '$refresh', 'params' => [], 'metadata' => ['type' => $type]]]]]];

    $this->postJson('/idle-probe', $payload)->assertOk();
    $this->travel(20)->minutes();
    $this->postJson('/idle-probe', $payload)->assertOk();
    $this->travel(20)->minutes();
    $this->postJson('/idle-probe', $payload)->assertStatus($signedIn ? 200 : 401);
})->with([['poll', false], ['user', true]]);

test('the time limit follows the setting', function () {
    app(UpdateSettings::class)->handle(['security.idle_minutes' => 10], admin());

    $this->actingAs(executive())->get('/')->assertOk();
    $this->travel(11)->minutes();
    $this->get('/')->assertRedirect('/login');
});

test('an open page can fetch its new token after signing in again', function () {
    $user = executive();

    $this->actingAs($user)->getJson('/session')->assertOk()->assertJson(['user' => $user->id])->assertJsonStructure(['token']);
});

test('signing out ends the session', function () {
    $this->actingAs(executive())->post('/logout')->assertRedirect();
    $this->assertGuest();
});

test('pages cannot be framed', function () {
    $this->get('/login')->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
});
