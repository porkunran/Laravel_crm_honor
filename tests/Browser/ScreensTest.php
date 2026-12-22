<?php

use App\Actions\Activities\AddNote;
use App\Actions\CustomFields\SaveCustomField;
use App\Actions\CustomFields\SaveCustomFieldValues;
use App\Actions\Leads\LogCall;
use App\Actions\Matches\RunMatching;
use App\Enums\AlertKind;
use App\Enums\Theme;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectMatch;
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
})->with(['/', '/people', '/teams', '/security', '/settings', '/settings/lists', '/settings/locations', '/settings/sources', '/settings/fields', '/settings/audit', '/styleguide'])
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
    foreach (['lead' => $lead, 'customer' => $customer] as $entity => $record) {
        $field = app(SaveCustomField::class)->handle(null, ['label' => 'Employer', 'entity' => $entity, 'type' => 'text']);
        app(SaveCustomFieldValues::class)->handle($record, [$field->field() => 'Tata Consultancy Services, Siruseri'], $priya);
    }
    $this->actingAs($manager);

    $page = visit(str_replace(['LEAD', 'CUSTOMER'], [$lead->id, $customer->id], $path))->resize($width, 900);

    // The tabs of a lead have no address of their own.
    if (preg_match('/tab=(\w+)/', $path, $tab) === 1) {
        $page->click("[wire\\:click=\"\$set('tab', '{$tab[1]}')\"]")->assertPresent("[wire\\:click=\"\$set('tab', '{$tab[1]}')\"][aria-pressed=true]");
    }

    $page->assertNoSmoke()->assertDontSee('Something went wrong')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
        ->screenshot(filename: 'm2-'.trim(preg_replace('/[^a-z]+/i', '-', $path), '-')."-{$width}-{$theme}");
})->with(['/?home', '/leads', '/leads/new', '/leads/LEAD', '/leads/LEAD?tab=requirement', '/leads/LEAD?tab=details', '/customers', '/customers/CUSTOMER', '/pipeline', '/follow-ups', '/follow-ups?view=week', '/follow-ups?view=month', '/projects', '/notifications'])
    ->with([375, 1440])->with(['light', 'dark']);

/** Matches, dashboards and reports, filled with four months of made-up leads. Filled once per screen, because that takes a second. */
test('report screens fit and run cleanly', function (string $path) {
    demoMonth();
    app(RunMatching::class)->all();
    $admin = admin();
    $project = Project::firstWhere('name', 'Green Court');
    $this->actingAs($admin);

    foreach (['light', 'dark'] as $theme) {
        $admin->update(['theme' => Theme::from($theme)]);
        $page = visit(str_replace('PROJECT', (string) $project->id, $path));

        foreach ([375, 1440] as $width) {
            $page->resize($width, 900)->wait(0.5)->assertNoSmoke()->assertDontSee('Something went wrong')
                ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)
                ->assertScript('document.documentElement.classList.contains("dark")', $theme === 'dark')
                ->screenshot(fullPage: true, filename: 'm5-'.trim((string) preg_replace('/[^a-z]+/i', '-', $path), '-')."-{$width}-{$theme}");
        }
    }
})->with(['/?home', '/matches', '/projects/PROJECT?tab=matches', '/reports', '/reports?tab=day', '/reports/records?measure=bookings&from=2027-02-01', '/reports/win-loss?period=last_month', '/reports/marketing', '/settings']);

test('the match pop-up and the spend form work on a phone in both themes', function (string $theme) {
    demoMonth();
    app(RunMatching::class)->all();
    $priya = User::firstWhere('email', 'priya@example.com');
    $priya->update(['theme' => Theme::from($theme)]);
    ProjectMatch::query()->where('project_id', Project::firstWhere('name', 'Green Court')->id)->update(['notified_at' => now()]);
    $this->actingAs($priya);
    visit('/leads')->resize(375, 800)->wait(0.7)->assertSee('Remind me tomorrow')->assertNoSmoke()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)->screenshot(fullPage: false, filename: "m5-popup-375-{$theme}")
        ->click('Remind me tomorrow')->wait(0.7)->assertDontSee('Remind me tomorrow');

    $admin = admin();
    $admin->update(['theme' => Theme::from($theme)]);
    $this->actingAs($admin);
    visit('/reports/marketing')->resize(375, 800)->click('Enter spend')->wait(0.7)->assertSee('Gold package')->assertNoSmoke()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)->screenshot(fullPage: false, filename: "m5-spend-375-{$theme}");
})->with(['light', 'dark']);

test('a call from a match is logged on a phone and opens a lead when they are interested', function (string $theme) {
    demoMonth();
    app(RunMatching::class)->all();
    $priya = User::firstWhere('email', 'priya@example.com');
    $priya->update(['theme' => Theme::from($theme)]);
    $this->actingAs($priya);

    visit('/matches')->resize(375, 800)->click('li button:has-text("Log call") >> nth=0')->wait(0.7)->assertSee('What happened?')
        ->click('[role=dialog] label:has-text("Callback")')->wait(0.7)->assertSee('Opens a new lead for this project')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth', true)->screenshot(fullPage: false, filename: "m5-match-call-375-{$theme}")
        ->click('[role=dialog] label[wire\\:key="f-next-choice-tomorrow"]')->press('Save')->wait(1)->assertSee('Matched to')->assertNoSmoke();
})->with(['light', 'dark']);
