<?php

use App\Models\Team;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

test('an admin signs in with a code', function () {
    $user = admin();

    visit('/login')->fill('email', $user->email)->fill('password', 'password')->click('button[type=submit]')
        ->assertPathIs('/two-factor-challenge')
        ->fill('code', oneTimeCode($user))->click('button[type=submit]')
        ->assertSee('Set up your team')->assertPathIs('/');
});

test('a person is added from a phone', function () {
    $this->actingAs(admin());

    visit('/people')->resize(375, 800)->press('Add person')
        ->assertVisible('#person-form-title')
        ->fill('#f-name', 'Asha')->fill('#f-email', 'asha@example.com')->fill('#f-phone', '98400 12345')
        ->press('Add and send invitation')
        ->assertSee('An invitation is on its way')->assertSee('Asha');

    expect(User::where('email', 'asha@example.com')->value('phone'))->toBe('+919840012345');
});

test('errors are listed and nothing typed is lost', function () {
    $this->actingAs(admin());

    visit('/people')->press('Add person')->fill('#f-name', 'Asha')->fill('#f-phone', '98400')
        ->press('Add and send invitation')
        ->assertSee('Enter a 10-digit mobile number')->assertValue('#f-name', 'Asha')
        ->assertAttribute('#f-email', 'aria-invalid', 'true');
});

test('the manager search picks a person', function () {
    $manager = manager();
    $this->actingAs(admin());

    visit('/teams')->press('Add your first team')->fill('#f-name', 'OMR sales')
        ->click('#f-manager-id')->type('#f-manager-id', mb_substr($manager->name, 0, 6))->click("li[role=option]:has-text(\"{$manager->name}\")")
        ->press('Save team')->assertSee("Manager: {$manager->name}");

    expect(Team::sole()->manager_id)->toBe($manager->id);
});

test('a server error on a save shows the reference, keeps the form and can be retried', function () {
    $this->actingAs(admin());
    config(['app.debug' => false]);
    $attempts = 0;
    $page = visit('/teams')->press('Add your first team')->fill('#f-name', 'OMR sales');
    Team::saving(function () use (&$attempts) {
        if (++$attempts === 1) {
            throw new RuntimeException('secret detail');
        }
    });

    $page->press('Save team')->assertSee('problem on our side')->assertSee('ERR-')->assertDontSee('secret detail')
        ->assertValue('#f-name', 'OMR sales')->assertVisible('button:has-text("Retry")')->screenshot(filename: 'state-server-error');
    expect($attempts)->toBe(1);

    $page->press('Retry')->assertSee('Team saved');
    expect(Team::sole()->name)->toBe('OMR sales');
});

test('an ended session keeps the form, which can be saved after signing in again', function () {
    $admin = admin();
    $this->actingAs($admin);
    $page = visit('/teams')->press('Add your first team')->fill('#f-name', 'OMR sales');
    Auth::logout();
    session()->flush();

    $page->press('Save team')->assertSee('Your session ended')->assertValue('#f-name', 'OMR sales')
        ->screenshot(filename: 'state-session-ended')
        ->click('a[target=_blank]:has-text("Sign in")');

    $this->actingAs($admin);
    $page->script('window.dispatchEvent(new Event("focus"))');
    $page->assertDontSee('Your session ended')->press('Save team')->assertSee('Team saved');
});

test('going offline shows the banner until the connection returns', function () {
    $this->actingAs(admin());
    $page = visit('/people');

    $page->script('window.dispatchEvent(new Event("offline"))');
    $page->assertSee("You're offline")->screenshot(filename: 'state-offline');
    $page->script('window.dispatchEvent(new Event("online"))');
    $page->assertDontSee("You're offline");
});
