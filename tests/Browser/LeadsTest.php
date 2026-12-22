<?php

use App\Enums\SystemStage;
use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\User;

/** By key, because in the evening "in 2 hours" also reads "Tomorrow, 9 am". */
const TOMORROW = '[role=dialog] label[wire\\:key="f-next-choice-tomorrow"]';

const PHONE = 'document.documentElement.scrollWidth <= window.innerWidth';

/** Radio chips are picked by their visible label, as a finger would. */
function chip(string $text): string
{
    return "[role=dialog] label:has-text(\"{$text}\")";
}

test('on a phone a lead is added, worked from New to Won, and every step is on its timeline', function () {
    $priya = executive();
    Project::factory()->create(['name' => 'Skyline OMR']);
    $this->actingAs($priya);

    $page = visit('/leads/new')->resize(375, 800)
        ->fill('#f-mobile', '98400 12345')->fill('#f-name', 'Prem Kumar')
        ->select('#f-source-id', 'Walk-in')->select('#f-project-id', 'Skyline OMR')->fill('#f-budget-max', '45')
        ->click('button:has-text("Save lead")')->assertSee('First call')->assertSee('Next action')->assertScript(PHONE, true);
    $lead = Lead::sole();
    $page->assertPathIs("/leads/{$lead->id}");

    $page->click('button:text-is("Log")')->click(chip('Connected'))->click(TOMORROW)->fill('#f-note', 'Likes Tower B')
        ->screenshot(filename: 'lead-log-call-375')->press('Save')
        ->assertSee('Stage: New → Contacted')->assertSee('Likes Tower B')->assertSee('Follow-up done: First call');

    $page->click('button:text-is("Log")')->click(chip('Visit fixed'))->fill('#f-next-date', now()->addDays(3)->format('d/m/Y'))->press('Save')
        ->assertSee('Stage: Contacted → Visit scheduled');

    // The visit is today now, and finishing it asks for feedback.
    $lead->nextVisit->update(['scheduled_at' => now()->subHour()]);
    $lead->nextFollowUp->update(['due_at' => now()->subHour()]);
    $page->press('Done')->assertSee('Say what happened')->screenshot(filename: 'visit-sheet-375')->click('button:has-text("Visit is over")')
        ->click(chip('Hot'))->click(chip('Yes'))->click(chip('Negotiation'))->fill('#f-next-date', now()->addDays(2)->format('d/m/Y'))->screenshot(filename: 'visit-feedback-375')->press('Save and finish')
        ->assertSee('Stage: Visit done → Negotiation')->assertSee('Visit done: Skyline OMR');

    $page->click('[aria-label="More actions"]')->press('Change stage')->click(chip('Won'))->assertVisible('#f-unit-label')
        ->fill('#f-unit-label', 'B504')->fill('#f-agreement-value', '46.2 L')->fill('#f-booking-amount', '2 L')
        ->screenshot(filename: 'lead-won-375')->press('Save booking')->assertSee('Skyline OMR, B504')
        ->assertNoSmoke()->assertScript(PHONE, true)->screenshot(filename: 'lead-timeline-375');

    expect($lead->fresh()->stage->system_meaning)->toBe(SystemStage::Won)
        ->and($lead->statusHistory()->orderBy('id')->pluck('to_stage_id')->map(fn (int $id) => MasterDataOption::find($id)->label)->all())->toBe(['New', 'Contacted', 'Visit scheduled', 'Visit done', 'Negotiation', 'Won']);
});

test('on a phone a lead is lost with a reason', function () {
    $priya = executive();
    $this->actingAs($priya);
    $lead = Lead::factory()->ownedBy($priya)->stage('new')->create();

    visit("/leads/{$lead->id}")->resize(375, 800)->click('[aria-label="More actions"]')->press('Close lead')
        ->press('Close as Lost')->assertSee('Choose a reason')
        ->select('#f-reason-id', 'Budget mismatch')->press('Close as Lost')
        ->assertSee('Lost: Budget mismatch')->assertNoSmoke();

    expect($lead->fresh()->closeReason())->toBe('Budget mismatch');
});

test('a card is dragged to the next stage, and dropping on Lost asks why', function () {
    $priya = executive();
    $this->actingAs($priya);
    $lead = Lead::factory()->ownedBy($priya)->create();
    $column = fn (string $key) => '[wire\\:sort\\:group-id="'.option("stage.{$key}")->id.'"]';

    $page = visit('/pipeline')->resize(2400, 900)->drag("[data-lead=\"{$lead->id}\"] p", $column('qualified'))->assertSee('Moved to Qualified');
    expect($lead->fresh()->stage->system_key)->toBe('stage.qualified');

    $page->drag("[data-lead=\"{$lead->id}\"] p", $column('lost'))->assertSee('Close as Lost')->screenshot(filename: 'board-lost');
    $page->press('Cancel')->assertVisible($column('qualified')." [data-lead=\"{$lead->id}\"]")->assertNoSmoke();
    expect($lead->fresh()->isOpen())->toBeTrue();
});

test('a follow-up is moved and search opens with the keyboard', function () {
    $priya = executive();
    $this->actingAs($priya);
    $lead = Lead::factory()->ownedBy($priya)->create();
    // Due today, also when the test runs late in the evening.
    $lead->nextFollowUp->update(['due_at' => now()->endOfDay()->startOfMinute()]);
    $name = $lead->customer->name;

    $page = visit('/follow-ups')->resize(1440, 900)->click("[aria-label=\"Move follow-up with {$name}\"]")->click(TOMORROW)->press('Move')->assertSee('Nothing more today');
    expect($lead->nextFollowUp()->first()->move_count)->toBe(1);

    $page->keys('#main', 'Control+k')->type('[role=dialog] input[type=search]', mb_substr($name, 0, 5))->assertSee($name)->assertNoSmoke();
});

test('a manager ticks leads and gives them to someone else', function (int $width) {
    [$manager, $priya] = managerWithExecutive();
    $ravi = User::factory()->executive($priya->team)->create(['name' => 'Ravi']);
    $lead = Lead::factory()->ownedBy($priya)->create();
    $this->actingAs($manager);

    $page = visit('/leads')->resize($width, 900)->click('button:has-text("Reassign")')->click('button:has-text("Select this page")')->assertSee('1 selected')
        ->assertScript(PHONE, true)->screenshot(filename: "reassign-select-{$width}")
        ->click('button:has-text("Give to")')->select('#f-to-id', 'Ravi')->screenshot(filename: "reassign-sheet-{$width}")
        ->click('[role=dialog] button[type=submit]:has-text("Reassign")')->assertSee('moved to Ravi')->assertNoSmoke();

    expect($lead->fresh()->owner_id)->toBe($ravi->id);
})->with([375, 1440]);
