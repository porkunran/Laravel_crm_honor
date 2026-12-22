<?php

use App\Enums\RoleName;
use App\Livewire\Access\People;
use App\Models\Team;
use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(fn () => Notification::fake());

test('an admin adds a person, who gets an invitation', function () {
    $team = Team::factory()->create();

    Livewire::actingAs(admin())->test(People::class)->call('create')
        ->set(['name' => 'Asha', 'email' => 'Asha@Example.com', 'phone' => '98400 12345', 'role' => 'executive', 'team_id' => $team->id])
        ->call('save')->assertHasNoErrors()->assertSet('formOpen', false)->assertDispatched('form-saved');

    $user = User::firstWhere('email', 'asha@example.com');
    expect($user->phone)->toBe('+919840012345')->and($user->team_id)->toBe($team->id)->and($user->roleName())->toBe(RoleName::Executive);
    Notification::assertSentTo($user, UserInvited::class);
});

test('mistakes are explained and nothing is saved', function () {
    $taken = executive();

    Livewire::actingAs(admin())->test(People::class)->call('create')
        ->set(['name' => 'A', 'email' => $taken->email, 'phone' => '98400'])
        ->assertHasErrors(['name', 'email', 'phone'])
        ->call('save')->assertSee('Someone already uses this email')->assertSee('Enter a 10-digit mobile number')
        ->assertSet('showErrorSummary', true)->assertSet('name', 'A')->assertDispatched('focus-first-error');

    expect(User::where('name', 'A')->exists())->toBeFalse();
});

test('an admin edits a person and their role', function () {
    $user = executive();

    Livewire::actingAs(admin())->test(People::class)->call('edit', $user->id)->assertSet('email', $user->email)
        ->set(['name' => 'New name', 'role' => 'manager'])->call('save')->assertHasNoErrors();

    expect($user->fresh()->name)->toBe('New name')->and($user->fresh()->roleName())->toBe(RoleName::Manager);
    $this->assertDatabaseHas('activity_log', ['event' => 'role_changed', 'subject_id' => $user->id]);
});

test('an admin cannot change their own role or deactivate themselves', function () {
    $admin = admin();
    $screen = Livewire::actingAs($admin)->test(People::class);

    $screen->call('edit', $admin->id)->set('role', 'executive')->call('save')->assertHasErrors('role');
    $screen->call('setActive', $admin->id, false)->assertDispatched('snackbar', type: 'warning');

    expect($admin->fresh()->roleName())->toBe(RoleName::Admin)->and($admin->fresh()->is_active)->toBeTrue();
});

test('deactivating signs the person out; they can be activated again', function () {
    $user = executive();
    DB::table('sessions')->insert(['id' => 's1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $screen = Livewire::actingAs(admin())->test(People::class);

    $screen->call('setActive', $user->id, false);
    expect($user->fresh()->is_active)->toBeFalse()->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse();

    $screen->call('setActive', $user->id, true);
    expect($user->fresh()->is_active)->toBeTrue();
});

test('someone who manages a team cannot be deactivated or made an executive', function () {
    $manager = manager();
    Team::factory()->managedBy($manager)->create();
    $screen = Livewire::actingAs(admin())->test(People::class);

    $screen->call('setActive', $manager->id, false)->assertDispatched('snackbar', type: 'warning');
    $screen->call('edit', $manager->id)->set('role', 'executive')->call('save')->assertHasErrors('role');

    expect($manager->fresh()->is_active)->toBeTrue();
});

test('an admin sends the invitation again and resets two-step sign-in', function () {
    $user = manager();
    $screen = Livewire::actingAs(admin())->test(People::class);

    $screen->call('sendInvite', $user->id);
    Notification::assertSentTo($user, UserInvited::class);

    $screen->call('resetTwoFactor', $user->id);
    expect($user->fresh()->hasEnabledTwoFactorAuthentication())->toBeFalse();
    $this->assertDatabaseHas('activity_log', ['event' => 'two_factor_reset', 'subject_id' => $user->id]);
});

test('a manager sees only their team and cannot change anyone', function () {
    $manager = manager();
    $mine = User::factory()->executive(Team::factory()->managedBy($manager)->create())->create(['name' => 'Mine Person']);
    User::factory()->executive(Team::factory()->create())->create(['name' => 'Other Person']);

    Livewire::actingAs($manager)->test(People::class)->assertSee('Mine Person')->assertDontSee('Other Person')->assertDontSee('Add person');

    foreach ([['create'], ['edit', $mine->id], ['save'], ['setActive', $mine->id, false], ['sendInvite', $mine->id], ['resetTwoFactor', $mine->id]] as $call) {
        Livewire::actingAs($manager)->test(People::class)->call(...$call)->assertForbidden();
    }
    expect($mine->fresh()->is_active)->toBeTrue();
});

test('an executive cannot open the screen', function () {
    $this->actingAs(executive())->get('/people')->assertForbidden();
});

test('search and filters narrow the list', function () {
    User::factory()->executive()->create(['name' => 'Kavitha', 'phone' => '+919840012345']);
    User::factory()->manager()->create(['name' => 'Suresh']);
    User::factory()->executive()->inactive()->create(['name' => 'Leaver']);
    $screen = Livewire::actingAs(admin())->test(People::class)->assertDontSee('Leaver');

    $screen->set('search', '98400 12')->assertSee('Kavitha')->assertDontSee('Suresh');
    $screen->set('search', '')->set('roleFilter', 'manager')->assertSee('Suresh')->assertDontSee('Kavitha');
    $screen->set('roleFilter', '')->set('status', 'inactive')->assertSee('Leaver')->assertDontSee('Suresh');
});
