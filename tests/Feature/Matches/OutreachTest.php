<?php

use App\Actions\Customers\RecordConsent;
use App\Actions\Matches\HideMatchPopup;
use App\Actions\Matches\LogMatchCall;
use App\Actions\Matches\SendMatchAlerts;
use App\Actions\Matches\SendMatchDetails;
use App\Actions\Matches\SendMatchesToAll;
use App\Actions\Matches\UpdateMatch;
use App\Enums\ActivityType;
use App\Enums\AlertKind;
use App\Enums\FollowUpType;
use App\Enums\IntegrationKind;
use App\Enums\MatchStatus;
use App\Enums\MediaKind;
use App\Enums\TemplatePurpose;
use App\Livewire\Matches\CallSheet;
use App\Livewire\Matches\Index;
use App\Livewire\Matches\Popup;
use App\Mail\MatchMessage;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Notifications\LeadAlert;
use App\Queries\MatchInbox;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** @param  array<string, mixed>  $customer */
function matchFor(User $owner, Project $project, int $score = 80, array $customer = []): ProjectMatch
{
    $lead = Lead::factory()->ownedBy($owner)->lost()->create(['project_id' => null]);
    $lead->customer->update($customer);

    return ProjectMatch::create(['requirement_id' => $lead->requirement_id, 'customer_id' => $lead->customer_id, 'project_id' => $project->id, 'unit_configuration_id' => $project->configurations()->value('id'),
        'score' => $score, 'criteria' => ['location' => 'yes', 'budget' => 'partly', 'bhk' => 'no'], 'notified_at' => now()])->fresh(['customer', 'project']);
}

function outreachAnswers(array $answer = ['messages' => [['id' => 'wamid.match']]], int $status = 200): void
{
    Http::fake(['graph.facebook.com/*' => Http::response($answer, $status)]);
}

beforeEach(function () {
    [$this->manager, $this->priya] = managerWithExecutive();
    $this->project = projectWithUnits('A101');
    $this->travelTo(CarbonImmutable::parse('2027-02-10 11:00'));
});

test('without WhatsApp connected, it opens with the text ready and the match counts as contacted', function () {
    $match = matchFor($this->priya, $this->project);
    $link = app(SendMatchDetails::class)->handle($match, 'whatsapp', $this->priya);

    expect($link)->toStartWith('https://wa.me/918')->and(urldecode($link))->toContain($this->project->name, '2 BHK', '₹40 L', $this->priya->name)
        ->and($match->refresh()->status)->toBe(MatchStatus::Contacted)->and($match->remind_at->toDateTimeString())->toBe('2027-02-12 11:00:00')
        ->and($match->customer->activities()->latest('id')->first()->title)->toBe("WhatsApp opened about {$this->project->name}");
});

test('the CRM sends an approved template only to a customer who agreed', function () {
    connected(IntegrationKind::WhatsApp);
    template(TemplatePurpose::Outreach, ['body' => 'Hello {{1}}, see {{2}}', 'variables' => ['customer', 'project']]);
    outreachAnswers();

    [$agreed, $silent] = [matchFor($this->priya, $this->project), matchFor($this->priya, $this->project)];
    app(RecordConsent::class)->handle($agreed->customer, 'whatsapp', 'Website form', null);

    expect(app(SendMatchDetails::class)->handle($agreed, 'whatsapp', $this->priya))->toBeNull()
        ->and(app(SendMatchDetails::class)->handle($silent, 'whatsapp', $this->priya))->toStartWith('https://wa.me/')
        ->and(WhatsAppMessage::sole())->customer_id->toBe($agreed->customer_id)->body->toBe("Hello {$agreed->customer->name}, see {$this->project->name}")->lead_id->toBeNull();
    Http::assertSentCount(1);
});

test('a message WhatsApp refuses leaves the match waiting', function () {
    connected(IntegrationKind::WhatsApp);
    template(TemplatePurpose::Outreach);
    outreachAnswers(['error' => ['message' => 'Bad', 'code' => 131026]], 400);
    $match = matchFor($this->priya, $this->project);
    app(RecordConsent::class)->handle($match->customer, 'whatsapp', 'Website form', null);

    expect(fn () => app(SendMatchDetails::class)->handle($match, 'whatsapp', $this->priya))->toThrow(ValidationException::class, 'Not sent')
        ->and($match->refresh()->status)->toBe(MatchStatus::New)->and($match->contacted_at)->toBeNull()->and(WhatsAppMessage::count())->toBe(0);
});

test('the email carries the brochure and answers go to the sender', function () {
    Storage::fake('local');
    Storage::disk('local')->put('projects/b.pdf', '%PDF');
    $this->project->media()->create(['kind' => MediaKind::Brochure, 'path' => 'projects/b.pdf', 'original_name' => 'Brochure.pdf', 'mime' => 'application/pdf', 'size' => 4, 'uploaded_by' => $this->manager->id]);
    $match = matchFor($this->priya, $this->project);

    (new MatchMessage($match, $this->priya))->assertHasReplyTo($this->priya->email)->assertHasSubject("{$this->project->name}: 2 BHK homes that fit what you looked for")->assertSeeInHtml($match->customer->name);
    expect((new MatchMessage($match, $this->priya))->attachments())->toHaveCount(1);

    Mail::fake();
    app(SendMatchDetails::class)->handle($match, 'email', $this->priya);
    Mail::assertSent(MatchMessage::class, fn (MatchMessage $mail) => $mail->hasTo($match->customer->email));
    expect($match->fresh()->status)->toBe(MatchStatus::Contacted)->and($match->customer->activities()->latest('id')->value('title'))->toBe("Email sent about {$this->project->name}");
});

test('details are never sent to someone who opted out, or by email without an address', function () {
    $optedOut = matchFor($this->priya, $this->project, customer: ['do_not_contact_at' => now()]);
    $noEmail = matchFor($this->priya, $this->project, customer: ['email' => null]);

    expect(fn () => app(SendMatchDetails::class)->handle($optedOut, 'whatsapp', $this->priya))->toThrow(ValidationException::class, 'asked not to be contacted')
        ->and(fn () => app(SendMatchDetails::class)->handle($noEmail, 'email', $this->priya))->toThrow(ValidationException::class, 'has no email yet')
        ->and(ProjectMatch::where('status', MatchStatus::New)->count())->toBe(2);
});

test('"send to all" uses WhatsApp for those who agreed, email for the others, and leaves the rest', function () {
    connected(IntegrationKind::WhatsApp);
    template(TemplatePurpose::Outreach);
    outreachAnswers();
    Mail::fake();
    $agreed = matchFor($this->priya, $this->project);
    app(RecordConsent::class)->handle($agreed->customer, 'whatsapp', 'Website form', null);
    $byEmail = matchFor($this->priya, $this->project);
    $neither = matchFor($this->priya, $this->project, customer: ['email' => null]);
    $optedOut = matchFor($this->priya, $this->project, customer: ['do_not_contact_at' => now()]);

    $result = app(SendMatchesToAll::class)->handle(new Collection([$agreed, $byEmail, $neither, $optedOut]), $this->priya);

    expect($result)->toBe(['sent' => 2, 'left' => 2])->and($neither->fresh()->status)->toBe(MatchStatus::New)->and($optedOut->fresh()->status)->toBe(MatchStatus::New)
        ->and(WhatsAppMessage::sole()->customer_id)->toBe($agreed->customer_id);
    Mail::assertSent(MatchMessage::class, 1);
});

test('if a queued message fails, the match waits again and the sender is told', function () {
    Notification::fake();
    connected(IntegrationKind::WhatsApp);
    template(TemplatePurpose::Outreach);
    outreachAnswers(['error' => ['message' => 'Bad', 'code' => 131026]], 400);
    $match = matchFor($this->priya, $this->project);
    app(RecordConsent::class)->handle($match->customer, 'whatsapp', 'Website form', null);
    app(SendMatchesToAll::class)->handle(new Collection([$match]), $this->priya);

    expect($match->fresh()->status)->toBe(MatchStatus::New);
    Notification::assertSentTo($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::MessageFailed && str_contains($alert->title, $match->customer->name));
});

test('two days without a reply bring one reminder; a new lead then gets a follow-up in two days', function () {
    Notification::fake();
    $match = matchFor($this->priya, $this->project);
    app(UpdateMatch::class)->contacted($match, $this->priya);
    app(SendMatchAlerts::class)->handle();
    Notification::assertNotSentTo($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::MatchNoReply);

    $this->travel(49)->hours();
    app(SendMatchAlerts::class)->handle();
    app(SendMatchAlerts::class)->handle();
    expect(Notification::sent($this->priya, LeadAlert::class, fn (LeadAlert $alert) => $alert->kind === AlertKind::MatchNoReply))->toHaveCount(1)
        ->and(app(MatchInbox::class)->counts($this->priya)['check'])->toBe(1);

    $lead = app(UpdateMatch::class)->convert($match->fresh(), $this->priya);
    expect($lead->stage->system_key)->toBe('stage.contacted')->and($lead->nextFollowUp->due_at->toDateTimeString())->toBe('2027-02-14 12:00:00')->and($lead->previous_lead_id)->not->toBeNull()
        ->and($match->fresh()->converted_lead_id)->toBe($lead->id)->and(timelineOf($lead)[0])->toBe("Matched to {$this->project->name}, 80 of 100");
});

test('a reply on WhatsApp opens the lead for the project we wrote about', function () {
    connected(IntegrationKind::WhatsApp);
    $match = matchFor($this->priya, $this->project);
    app(SendMatchDetails::class)->handle($match, 'whatsapp', $this->priya);
    whatsAppFrom(ltrim($match->customer->primary_phone, '+'), ['text' => ['body' => 'Yes, please send details']])->assertOk();

    $lead = Lead::query()->open()->where('customer_id', $match->customer_id)->sole();
    expect($lead->project_id)->toBe($this->project->id)->and($lead->owner_id)->toBe($this->priya->id)->and($match->fresh()->status)->toBe(MatchStatus::Converted);
});

test('several unit types of a project are one row, dealt with together', function () {
    $match = matchFor($this->priya, $this->project, 70);
    $other = $this->project->configurations()->first()->replicate();
    $other->fill(['bhk' => 3])->save();
    $best = tap($match->replicate()->fill(['unit_configuration_id' => $other->id, 'score' => 90]))->save();

    $inbox = app(MatchInbox::class);
    expect($inbox->get($this->priya)->pluck('id')->all())->toBe([$best->id])->and($inbox->counts($this->priya)['new'])->toBe(1)->and($inbox->funnel($this->priya, $this->project->id)['matched'])->toBe(1);
    app(UpdateMatch::class)->dismiss($best, option('dismiss_reason.other'), $this->priya);
    expect($match->fresh()->status)->toBe(MatchStatus::Dismissed);
});

test('the inbox lists only matches of customers the person may see', function () {
    $match = matchFor($this->priya, $this->project);
    $id = $match->id;

    $stranger = Livewire::actingAs(executive())->test(Index::class)->assertDontSee($match->customer->name);
    foreach ([['send', $id, 'whatsapp'], ['convert', $id], ['askReason', $id]] as $call) {
        (clone $stranger)->call(...$call)->assertForbidden();
    }

    Livewire::actingAs($this->manager)->test(Index::class)->assertSee($match->customer->name)->set('person', (string) $this->manager->id)->assertDontSee($match->customer->name);
    $page = Livewire::actingAs($this->priya)->test(Index::class)->assertSee([$match->customer->name, $this->project->name, '80']);
    $page->call('send', $id, 'whatsapp')->assertDispatched('open-link')->call('choose', 'contacted')->assertSee($match->customer->name);
    $page->call('askReason', $id)->call('save')->assertHasErrors('reason_id')->set('reason_id', (string) option('dismiss_reason.other')->id)->call('save')->assertHasNoErrors()->call('choose', 'dismissed')->assertSee($match->customer->name);
});

test('sending to all from the inbox needs a project and reaches only own customers', function () {
    Mail::fake();
    [$mine, $theirs] = [matchFor($this->priya, $this->project), matchFor(executive(), $this->project)];
    Livewire::actingAs($this->priya)->test(Index::class)->call('sendToAll')->assertNotFound();
    Livewire::actingAs($this->priya)->test(Index::class, ['project' => ''])->set('project', (string) $this->project->id)->call('sendToAll')->assertDispatched('snackbar');

    expect($mine->fresh()->status)->toBe(MatchStatus::Contacted)->and($theirs->fresh()->status)->toBe(MatchStatus::New);
});

test('the pop-up shows the owner their own matches until closed, and again tomorrow when asked', function () {
    $match = matchFor($this->priya, $this->project);
    matchFor(executive(), projectWithUnits('B1'));

    Livewire::actingAs($this->manager)->test(Popup::class)->assertDontSee('fits');
    $popup = Livewire::actingAs($this->priya)->test(Popup::class)->assertSee("{$this->project->name} fits 1 of your customers")->assertSee($match->customer->name);
    $popup->call('later')->assertDontSee($match->customer->name);
    $this->travelTo(CarbonImmutable::parse('2027-02-11 08:59'));
    Livewire::actingAs($this->priya)->test(Popup::class)->assertDontSee($match->customer->name);
    $this->travelTo(CarbonImmutable::parse('2027-02-11 09:01'));
    Livewire::actingAs($this->priya)->test(Popup::class)->assertSee($match->customer->name)->call('close')->assertDontSee($match->customer->name);
    Livewire::actingAs($this->priya)->test(Popup::class)->assertDontSee($match->customer->name);
    expect($match->fresh()->status)->toBe(MatchStatus::New);
});

test('the pop-up refuses matches of other people and hides only their owner\'s', function () {
    $match = matchFor($this->priya, $this->project);
    Livewire::actingAs(executive())->test(Popup::class)->call('send', $match->id, 'whatsapp')->assertForbidden();
    app(HideMatchPopup::class)->handle(executive(), $this->project->id);
    expect($match->fresh()->seen_at)->toBeNull();
});

test('the pop-up waits until the alert has gone out and sends to all shown', function () {
    Mail::fake();
    $match = matchFor($this->priya, $this->project);
    $second = matchFor($this->priya, $this->project);
    ProjectMatch::query()->update(['notified_at' => null]);
    Livewire::actingAs($this->priya)->test(Popup::class)->assertDontSee('fits');
    ProjectMatch::query()->update(['notified_at' => now()]);
    Livewire::actingAs($this->priya)->test(Popup::class)->assertSee('fits 2 of your customers')->call('sendToAll')->assertDontSee('fits');
    expect([$match->fresh()->status, $second->fresh()->status])->toBe([MatchStatus::Contacted, MatchStatus::Contacted]);
});

test('a call that shows interest opens the linked lead with the call and its follow-up', function (string $outcome, string $stage, FollowUpType $type) {
    $match = matchFor($this->priya, $this->project);
    Livewire::actingAs($this->priya)->test(CallSheet::class)->dispatch('open-match-call', match: $match->id)
        ->call('save')->assertHasErrors('outcome')
        ->set('outcome', (string) option("call_outcome.{$outcome}")->id)->set('note', 'Wants to see it')->set('next_choice', 'pick')->call('save')->assertHasErrors('next_date')
        ->set('next_date', '2027-02-13')->set('next_time', '15:00')->call('save')->assertHasNoErrors()->assertRedirect();

    $lead = Lead::query()->open()->where('customer_id', $match->customer_id)->sole();
    expect($match->fresh()->status)->toBe(MatchStatus::Converted)->and($lead->project_id)->toBe($this->project->id)->and($lead->stage->system_key)->toBe($stage)
        ->and($lead->nextFollowUp->due_at->toDateTimeString())->toBe('2027-02-13 15:00:00')->and($lead->nextFollowUp->type)->toBe($type)
        ->and($lead->activities()->where('type', ActivityType::Call)->sole()->body)->toBe('Wants to see it');
})->with([
    ['visit_fixed', 'stage.visit_scheduled', FollowUpType::Visit],
    ['callback', 'stage.contacted', FollowUpType::Call],
    ['future_prospect', 'stage.contacted', FollowUpType::Call],
]);

test('any other call opens no lead and stays on the customer', function (string $outcome, MatchStatus $status) {
    $match = matchFor($this->priya, $this->project);
    $sheet = Livewire::actingAs($this->priya)->test(CallSheet::class)->dispatch('open-match-call', match: $match->id)->set('outcome', (string) option("call_outcome.{$outcome}")->id);

    if ($outcome === 'not_interested') {
        $sheet->call('save')->assertHasErrors('reason_id')->set('reason_id', (string) option('dismiss_reason.not_looking')->id);
    }

    $sheet->call('save')->assertHasNoErrors()->assertDispatched('match-updated');
    expect($match->fresh()->status)->toBe($status)->and(Lead::query()->open()->exists())->toBeFalse()
        ->and($match->customer->activities()->where('type', ActivityType::Call)->sole()->title)->toBe("Call about {$this->project->name}");
})->with([['connected', MatchStatus::Contacted], ['rnr', MatchStatus::New], ['not_interested', MatchStatus::Dismissed], ['wrong_number', MatchStatus::Dismissed]]);

test('a call is logged only by those who work the customer, and not after an opt-out', function () {
    $match = matchFor($this->priya, $this->project);
    Livewire::actingAs(executive())->test(CallSheet::class)->dispatch('open-match-call', match: $match->id)->assertForbidden();

    $match->customer->update(['do_not_contact_at' => now()]);
    expect(fn () => app(LogMatchCall::class)->handle($match->fresh(), option('call_outcome.connected'), $this->priya))->toThrow(ValidationException::class, 'asked not to be contacted');
});
