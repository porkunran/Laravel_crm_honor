<?php

use App\Actions\Activities\AddNote;
use App\Actions\Leads\LogCall;
use App\Enums\AlertKind;
use App\Enums\Theme;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Team;
use App\Models\User;
use App\Notifications\LeadAlert;

/** Screens open without script errors or sideways scrolling, on a phone and on a desktop, in both themes. */
test('screens fit and run cleanly', function (string $path, int $width, string $theme) {
    $admin = admin();
    $admin->update(['theme' => Theme::from($theme)]);
    User::factory()->executive(Team::factory()->managedBy(manager())->create())->create();
    $this->actingAs($admin);

    $page = visit($path)->resize($width, 900);

    $page->assertNoSmoke()->assertDontSee('Something went wrong')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->screenshot(filename: trim(str_replace('/', '-', $path), '-').'home'."-{$width}-{$theme}");
})->with(['/', '/people', '/teams', '/security', '/settings', '/settings/lists', '/settings/locations', '/settings/audit', '/styleguide'])
    ->with([375, 1440])->with(['light', 'dark']);

test('guest and error pages fit a phone', function (string $path) {
    visit($path)->resize(375, 800)->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->screenshot(filename: 'guest-'.trim(str_replace('/', '-', $path), '-'));
})->with(['/login', '/forgot-password', '/no-such-page']);

/** The same check for the lead screens, filled with leads in every state. "ID" is a busy lead. */
test('lead screens fit and run cleanly', function (string $path, int $width, string $theme) {
    [$manager, $priya] = managerWithExecutive();
    $manager->update(['theme' => Theme::from($theme)]);
    $customer = Customer::factory()->create(['name' => 'Venkatasubramanian Krishnamoorthy']);
    $old = Lead::factory()->ownedBy($priya)->lost()->create(['customer_id' => $customer->id]);
    $lead = Lead::factory()->ownedBy($priya)->create(['customer_id' => $customer->id, 'previous_lead_id' => $old->id, 'is_high_priority' => true]);
    app(AddNote::class)->handle($lead, 'Wants an east-facing flat near the school', $priya);
    app(LogCall::class)->handle($lead, option('call_outcome.rnr'), $priya, note: 'No answer');
    foreach (['new', 'qualified', 'negotiation'] as $stage) {
        Lead::factory()->ownedBy($priya)->stage($stage)->create();
    }
    Lead::factory()->ownedBy($priya)->create()->nextFollowUp->update(['due_at' => now()->subDay()]);
    $manager->notify(new LeadAlert(AlertKind::MovedOften, 'Follow-up moved 3 times', 'Venkatasubramanian Krishnamoorthy', "/leads/{$lead->id}"));
    $this->actingAs($manager);

    visit(str_replace(['LEAD', 'CUSTOMER'], [$lead->id, $customer->id], $path))->resize($width, 900)->assertNoSmoke()->assertDontSee('Something went wrong')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->screenshot(filename: 'm2-'.trim(preg_replace('/[^a-z]+/i', '-', $path), '-')."-{$width}-{$theme}");
})->with(['/?home', '/leads', '/leads/new', '/leads/LEAD', '/leads/LEAD?tab=requirement', '/customers', '/customers/CUSTOMER', '/pipeline', '/follow-ups', '/follow-ups?view=week', '/follow-ups?view=month', '/projects', '/notifications'])
    ->with([375, 1440])->with(['light', 'dark']);
