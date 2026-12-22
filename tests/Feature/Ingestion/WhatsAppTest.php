<?php

use App\Actions\Customers\RecordConsent;
use App\Actions\Customers\SetDoNotContact;
use App\Actions\Visits\ScheduleVisit;
use App\Actions\Visits\SendVisitReminders;
use App\Actions\WhatsApp\SendWhatsAppMessage;
use App\Actions\WhatsApp\SyncWhatsAppTemplates;
use App\Enums\AlertKind;
use App\Enums\EventOutcome;
use App\Enums\EventStatus;
use App\Enums\IntegrationKind;
use App\Enums\TemplatePurpose;
use App\Livewire\Leads\MessageSheet;
use App\Models\Consent;
use App\Models\InboundEvent;
use App\Models\Lead;
use App\Models\User;
use App\Models\WhatsAppMessage;
use App\Models\WhatsAppTemplate;
use App\Notifications\Channels\WhatsAppChannel;
use App\Notifications\LeadAlert;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function whatsAppAnswers(): void
{
    Http::fake(['*/20002/messages' => fn () => Http::response(['messages' => [['id' => 'wamid.out'.uniqid()]]])]);
}

function openLeadOf(User $executive): Lead
{
    return Lead::factory()->ownedBy($executive)->create();
}

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-08 11:00')));

test('a new chat becomes a lead, the next line joins it, and a repeat is dropped', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    whatsAppFrom('919840012345', ['id' => 'wamid.1'])->assertOk();
    whatsAppFrom('919840012345', ['id' => 'wamid.1']);
    whatsAppFrom('919840012345', ['id' => 'wamid.2', 'text' => ['body' => 'Also parking?']]);

    $lead = Lead::sole();
    expect($lead->source->system_key)->toBe('whatsapp')->and($lead->customer->name)->toBe('Nisha P')->and($lead->customer->agreedToWhatsApp())->toBeTrue()->and($lead->customer->whatsAppWindowOpen())->toBeTrue()
        ->and(InboundEvent::orderBy('id')->pluck('outcome')->all())->toBe([EventOutcome::NewLead, EventOutcome::Message])->and(WhatsAppMessage::count())->toBe(2)
        ->and(timelineOf($lead))->toContain('WhatsApp message from customer');
});

test('messages of our own people, other numbers and wrong signatures make no lead', function () {
    connected(IntegrationKind::WhatsApp);
    executive()->update(['phone' => '+919840012345']);
    whatsAppFrom('919840012345');
    expect(InboundEvent::sole()->status)->toBe(EventStatus::Ignored)->and(Lead::count())->toBe(0);

    signedWebhook('whatsapp', ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '9'], 'messages' => [['id' => 'a', 'from' => '919840099999']]]]]]]])->assertOk();
    signedWebhook('whatsapp', [], 'guess')->assertForbidden();
    expect(InboundEvent::count())->toBe(1);
});

test('a photo is noted in words', function () {
    connected(IntegrationKind::WhatsApp);
    whatsAppFrom('919840012345', ['type' => 'image', 'image' => ['id' => '1', 'caption' => 'This flat']]);
    expect(Lead::sole()->message)->toContain('Sent a photo')->toContain('This flat');
});

test('free text goes out within 24 hours of their message, later only a template', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    whatsAppAnswers();
    whatsAppFrom('919840012345');
    $lead = Lead::sole();
    $send = app(SendWhatsAppMessage::class);

    expect($send->handle($lead, null, 'Yes, it is', $priya)->status)->toBe('sent')->and(timelineOf($lead))->toContain('WhatsApp sent');
    $this->travel(25)->hours();
    expect(fn () => $send->handle($lead->fresh(), null, 'Hello?', $priya))->toThrow(ValidationException::class, 'only allows a template');

    $send->handle($lead->fresh(), template(TemplatePurpose::Outreach), null, $priya);
    Http::assertSent(fn (Request $request) => $request['type'] === 'template' && $request['to'] === '919840012345' && $request['template']['components'][0]['parameters'][0]['text'] === 'Nisha P');
});

test('a template needs the customer\'s agreement, which is recorded', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    whatsAppAnswers();
    $lead = openLeadOf($priya);
    $template = template(TemplatePurpose::Outreach);

    expect(fn () => app(SendWhatsAppMessage::class)->handle($lead, $template, null, $priya))->toThrow(ValidationException::class, 'Ask the customer first');
    app(SendWhatsAppMessage::class)->handle($lead, $template, null, $priya, agreed: true);
    expect($lead->customer->agreedToWhatsApp())->toBeTrue()->and(Consent::sole()->source)->toContain($priya->name);
});

test('nothing is recorded as sent when WhatsApp refuses, and do-not-contact stops it', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    Http::fake(['*' => Http::response(['error' => ['code' => 131026, 'message' => 'Not on WhatsApp']], 400)]);
    $lead = openLeadOf($priya);
    $template = template(TemplatePurpose::Outreach);
    expect(fn () => app(SendWhatsAppMessage::class)->handle($lead, $template, null, $priya, true))->toThrow(ValidationException::class, 'Not sent');
    expect(WhatsAppMessage::count())->toBe(0)->and(Consent::count())->toBe(0);

    app(RecordConsent::class)->handle($lead->customer, Consent::WHATSAPP, 'form', null);
    app(SetDoNotContact::class)->handle($lead->customer, true, $priya);
    expect($lead->customer->fresh()->agreedToWhatsApp())->toBeFalse();
});

test('delivery news moves forward only, and a failure tells the sender', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    $lead = openLeadOf($priya);
    $message = WhatsAppMessage::create(['customer_id' => $lead->customer_id, 'lead_id' => $lead->id, 'user_id' => $priya->id, 'direction' => 'out', 'external_id' => 'wamid.x', 'body' => 'Hi', 'status' => 'sent']);
    $news = fn (string $status, array $more = []) => signedWebhook('whatsapp', ['entry' => [['changes' => [['value' => ['metadata' => ['phone_number_id' => '20002'], 'statuses' => [['id' => 'wamid.x', 'status' => $status] + $more]]]]]]])->assertOk();

    $news('read');
    $news('delivered');
    expect($message->fresh()->status)->toBe('read');
    $news('failed', ['errors' => [['title' => 'Undeliverable']]]);
    expect($message->fresh()->problem)->toBe('Undeliverable')->and($priya->notifications()->count())->toBe(1);
});

test('an executive gets a new-lead alert on WhatsApp, and at night only in the morning', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    $priya->update(['phone' => '+919840011111']);
    template(TemplatePurpose::Alert, ['body' => '{{1}}: {{2}} {{3}}', 'variables' => ['executive', 'alert_title', 'alert_link']]);
    whatsAppAnswers();
    enquire();
    Http::assertSent(fn (Request $request) => $request['to'] === '919840011111');

    $alert = new LeadAlert(AlertKind::NewLead, 'New lead', 'x', '/');
    expect($alert->withDelay($priya, WhatsAppChannel::class))->toBeNull();
    $this->travelTo(CarbonImmutable::parse('2026-12-08 22:00'));
    expect($alert->withDelay($priya, WhatsAppChannel::class)->format('d H:i'))->toBe('09 09:00');
});

test('a customer who agreed gets the visit reminder on WhatsApp', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    $lead = openLeadOf($priya);
    app(RecordConsent::class)->handle($lead->customer, Consent::WHATSAPP, 'form', null);
    template(TemplatePurpose::VisitReminder, ['body' => 'Visit on {{1}}', 'variables' => ['visit_time']]);
    whatsAppAnswers();
    app(ScheduleVisit::class)->handle($lead, CarbonImmutable::parse('2026-12-10 11:00'), [], $priya);
    $this->travelTo(CarbonImmutable::parse('2026-12-09 11:05'));
    app(SendVisitReminders::class)->handle();

    expect(WhatsAppMessage::sole()->body)->toContain('10/12/2026')->and(timelineOf($lead))->toContain('Visit reminder sent on WhatsApp');
});

test('templates are copied from Meta and keep their use', function () {
    $integration = connected(IntegrationKind::WhatsApp);
    $mine = template(TemplatePurpose::Outreach, ['name' => 'hello']);
    template(TemplatePurpose::Alert, ['name' => 'gone']);
    Http::fake(['*/30003/message_templates*' => Http::response(['data' => [['name' => 'hello', 'language' => 'en', 'status' => 'APPROVED', 'components' => [['type' => 'BODY', 'text' => 'Dear {{1}}, {{2}}']]]]])]);
    app(SyncWhatsAppTemplates::class)->handle($integration);

    expect(WhatsAppTemplate::sole()->id)->toBe($mine->id)->and($mine->fresh())->body->toBe('Dear {{1}}, {{2}}')->purpose->toBe(TemplatePurpose::Outreach)->isReady()->toBeFalse();
});

test('the message sheet sends from the CRM, and not for someone else\'s lead', function () {
    connected(IntegrationKind::WhatsApp);
    [, $priya] = managerWithExecutive();
    $lead = openLeadOf($priya);
    $template = template(TemplatePurpose::Outreach);
    whatsAppAnswers();

    Livewire::actingAs($priya)->test(MessageSheet::class)->call('show', lead: $lead->id, channel: 'whatsapp')->assertSet('via', 'crm')->assertSet('template_id', $template->id)->assertSee('Hello '.$lead->customer->name)
        ->call('save')->assertHasErrors('agreed')->set('agreed', true)->call('save')->assertHasNoErrors()->assertSet('open', false);
    expect(WhatsAppMessage::count())->toBe(1);

    Livewire::actingAs(executive())->test(MessageSheet::class)->call('show', lead: $lead->id, channel: 'whatsapp')->assertForbidden();
});

test('without a connection the sheet opens WhatsApp as before', function () {
    [, $priya] = managerWithExecutive();
    Livewire::actingAs($priya)->test(MessageSheet::class)->call('show', lead: openLeadOf($priya)->id, channel: 'whatsapp')->assertSet('via', 'app')->call('save')->assertDispatched('open-link');
});
