<?php

use App\Enums\EventStatus;
use App\Enums\IntegrationKind;
use App\Enums\TemplatePurpose;
use App\Livewire\Dashboard\Home;
use App\Livewire\Integrations\Inbox;
use App\Livewire\Integrations\Index;
use App\Livewire\Integrations\MetaForms;
use App\Livewire\Integrations\ProjectNames;
use App\Livewire\Integrations\ReviewQueue;
use App\Livewire\Integrations\Templates;
use App\Livewire\Leads\ExtrasSheet;
use App\Livewire\Leads\Index as LeadIndex;
use App\Models\InboundEvent;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\LeadForm;
use App\Models\ProjectAlias;
use Livewire\Livewire;

function reviewEvent(array $payload = ['name' => 'Nisha P', 'mobile' => '98400', 'email' => 'nisha@example.com']): InboundEvent
{
    return InboundEvent::create(['integration_id' => Integration::of(IntegrationKind::Website)->id, 'external_id' => uniqid(), 'source_key' => 'website', 'form_name' => 'Brochure form', 'payload' => $payload, 'status' => EventStatus::Review, 'problem' => 'Not a number we can call', 'received_at' => now()]);
}

test('only admins open integrations or any part of it', function () {
    foreach ([manager(), executive()] as $user) {
        $this->actingAs($user)->get('/settings/integrations')->assertForbidden();

        foreach ([Index::class, ReviewQueue::class, MetaForms::class, Inbox::class, Templates::class, ProjectNames::class] as $component) {
            Livewire::actingAs($user)->test($component)->assertForbidden();
        }
    }
    $this->actingAs(admin())->get('/settings/integrations')->assertOk()->assertSee('Website forms')->assertSee('Not connected');
});

test('connecting needs every field, tests for real and never shows a stored secret', function () {
    Http::fake(['*/10001?*' => Http::response(['name' => 'Honour Page']), '*/subscribed_apps' => Http::response(['success' => true]), '*/leadgen_forms*' => Http::response(['data' => []])]);
    $page = Livewire::actingAs(admin())->test(Index::class)->call('connect', 'meta')->call('save')->assertHasErrors(['values.page_id', 'values.access_token', 'values.app_secret'])
        ->set('values.page_id', '10001')->set('values.access_token', 'very-secret-token')->set('values.app_secret', 'app-secret')->call('save')->assertHasNoErrors()->assertDispatched('snackbar')->assertSet('values.access_token', '');
    $meta = Integration::of(IntegrationKind::Meta);
    expect($meta->is_enabled)->toBeTrue()->and($meta->credential('access_token'))->toBe('very-secret-token')->and($meta->credential('verify_token'))->toHaveLength(40);

    $page->call('connect', 'meta')->assertDontSee('very-secret-token')->call('save')->assertHasNoErrors();
    expect($meta->fresh()->credential('access_token'))->toBe('very-secret-token');
    expect(DB::table('activity_log')->where('log_name', 'integrations')->pluck('properties')->implode(''))->not->toContain('very-secret-token');

    $old = $meta->fresh()->credential('verify_token');
    $page->call('renewSecret');
    expect($meta->fresh()->credential('verify_token'))->not->toBe($old);
    $page->set('enabled', false)->call('save')->assertSet('open', false);
    expect($meta->fresh()->is_enabled)->toBeFalse();
});

test('wrong keys are saved but the reason is shown', function () {
    connected(IntegrationKind::WhatsApp);
    Http::fake(['*' => Http::response(['error' => ['code' => 190]], 400)]);
    Livewire::actingAs(admin())->test(Index::class)->call('connect', 'whatsapp')->call('save')->assertHasErrors('connection')->assertSet('open', true)->call('test', 'whatsapp')->assertDispatched('snackbar', type: 'warning');
    expect(Integration::of(IntegrationKind::WhatsApp)->hasProblem())->toBeTrue();
});

test('WhatsApp and the website form are tested for real', function () {
    connected(IntegrationKind::WhatsApp);
    connected(IntegrationKind::Website);
    Http::fake(['*/20002?*' => Http::response(['display_phone_number' => '+91 98400 12345', 'verified_name' => 'Honour']), '*/subscribed_apps' => Http::response(['success' => true]), '*/message_templates*' => Http::response(['data' => []]), '*/api/leads' => Http::response(['message' => 'x'], 422)]);
    Livewire::actingAs(admin())->test(Index::class)->call('test', 'whatsapp')->assertDispatched('snackbar', type: 'success')->call('test', 'website')->assertDispatched('snackbar', type: 'success');
});

test('an admin saves a reviewed enquiry as a lead', function () {
    $event = reviewEvent();
    Livewire::actingAs(admin())->test(ReviewQueue::class)->assertSee('Not a number we can call')->call('view', $event->id)->assertSet('name', 'Nisha P')->assertSet('source_id', source('website')->id)->assertSee('Mobile: 98400')
        ->call('save')->assertHasErrors('mobile')->set('mobile', '98400 12345')->call('save')->assertHasNoErrors()->assertSet('open', false);

    $lead = Lead::sole();
    expect($event->fresh())->status->toBe(EventStatus::Processed)->lead_id->toBe($lead->id)->and($lead->form_name)->toBe('Brochure form')->and($lead->project_unknown)->toBeTrue()->and($lead->customer->email)->toBe('nisha@example.com');
});

test('a reviewed enquiry can be left out, brought back, and read again', function () {
    connected(IntegrationKind::Website);
    $event = reviewEvent();
    $page = Livewire::actingAs(admin())->test(ReviewQueue::class)->call('ignore', $event->id);
    expect($event->fresh()->status)->toBe(EventStatus::Ignored);
    $page->set('show', 'ignored')->assertSee('Left out by')->call('tryAgain', $event->id);
    expect($event->fresh()->status)->toBe(EventStatus::Review);
    $event->update(['status' => EventStatus::Processed]);
    $page->call('ignore', $event->id)->assertDispatched('snackbar', type: 'warning');
});

test('every kind of stored content can be read', function (array $payload, string $text, string $mobile) {
    Livewire::actingAs(admin())->test(ReviewQueue::class)->call('view', reviewEvent($payload)->id)->assertSee($text)->assertSet('mobile', $mobile);
})->with([
    [['from' => 'a@b.c', 'subject' => 'New lead', 'text' => "Call Nisha\n98400 12345", 'html' => ''], 'Call Nisha', '+91 98400 12345'],
    [['message' => ['type' => 'text', 'from' => '919840012345', 'text' => ['body' => 'Hi there']], 'name' => 'Nisha'], 'Hi there', '+91 98400 12345'],
    [['leadgen_id' => '1', 'lead' => ['field_data' => [['name' => 'phone_number', 'values' => ['9840012345']]]]], 'Phone Number', '+91 98400 12345'],
    [['leadgen_id' => '777123'], 'Leadgen Id', ''],
]);

test('a Meta form gets its project and question mapping', function () {
    $integration = connected(IntegrationKind::Meta);
    $project = projectWithUnits('A101');
    $form = LeadForm::create(['integration_id' => $integration->id, 'external_id' => '777', 'name' => 'OMR', 'questions' => [['key' => 'full_name', 'label' => 'Full name'], ['key' => 'q2', 'label' => 'Reach me at']]]);
    Livewire::actingAs(admin())->test(MetaForms::class)->assertSee('Choose project')->call('edit', $form->id)->assertSet('fields', ['name', 'message'])->set('project_id', $project->id)
        ->set('fields.1', 'name')->call('save')->assertHasErrors('fields.0')->set('fields.1', 'mobile')->call('save')->assertHasNoErrors();
    expect($form->fresh())->project_id->toBe($project->id)->field_map->toEqual(['full_name' => 'name', 'q2' => 'mobile']);

    Http::fake(['*/777/test_leads' => Http::response(['id' => '1']), '*/leadgen_forms*' => Http::response(['error' => ['code' => 190]], 400)]);
    Livewire::test(MetaForms::class)->call('sendTest', $form->id)->assertDispatched('snackbar', type: 'success')->call('refresh')->assertDispatched('snackbar', type: 'warning');
});

test('templates are given a use, and every blank a value', function () {
    connected(IntegrationKind::WhatsApp);
    $template = template(TemplatePurpose::Outreach, ['purpose' => null, 'variables' => null, 'body' => 'Hi {{1}}, {{2}}']);
    Livewire::actingAs(admin())->test(Templates::class)->assertSee('Not used')->call('edit', $template->id)->set('purpose', 'outreach')->call('save')->assertHasErrors('variables.0')
        ->set('variables', ['customer', 'project'])->call('save')->assertHasNoErrors();
    expect($template->fresh()->isReady())->toBeTrue();
    Http::fake(['*' => Http::response(['data' => []])]);
    Livewire::test(Templates::class)->call('refresh')->assertDispatched('snackbar', type: 'success');
});

test('senders and project names are added and removed', function () {
    connected(IntegrationKind::PortalEmail);
    $project = projectWithUnits('A101');
    Livewire::actingAs(admin())->test(Inbox::class)->set('pattern', 'nonsense')->set('portal', 'housing')->call('add')->assertHasErrors('pattern')->set('pattern', '*@portal.com')->call('add')->assertHasNoErrors()->assertSee('*@portal.com')
        ->call('remove', '*@portal.com')->assertDontSee('Remove *@portal.com');
    $names = Livewire::test(ProjectNames::class)->set('alias', 'abc')->set('project_id', $project->id)->call('add')->assertHasErrors('alias')->set('alias', 'Skyline Two')->call('add')->assertHasNoErrors()->assertSee('Skyline Two');
    $names->call('remove', ProjectAlias::sole()->id);
    expect(ProjectAlias::count())->toBe(0);
});

test('the leads list says what arrived since it was opened', function () {
    [$manager, $priya] = managerWithExecutive();
    $page = Livewire::actingAs($priya)->test(LeadIndex::class)->assertDontSee('since you opened');
    enquire(['source_id' => source('website')->id, 'form_name' => 'Brochure form']);
    Lead::query()->update(['owner_id' => $priya->id]);
    enquire(['mobile' => '9840099999'], $priya);
    $page->call('$refresh')->assertSee('1 new lead')->assertSee('1 from Website')->assertSee('Brochure form')->call('seeNew')->assertSet('show', 'new')->assertDontSee('since you opened');
});

test('a lead without a known project gets one', function () {
    [, $priya] = managerWithExecutive();
    $project = projectWithUnits('A101');
    $lead = Lead::factory()->ownedBy($priya)->create(['project_id' => null, 'project_unknown' => true]);
    Livewire::actingAs($priya)->test(ExtrasSheet::class)->call('show', lead: $lead->id, mode: 'first_project')->call('save')->assertHasErrors('project_id')->set('project_id', $project->id)->call('save')->assertHasNoErrors();
    expect($lead->fresh())->project_id->toBe($project->id)->project_unknown->toBeFalse();
    Livewire::actingAs(executive())->test(ExtrasSheet::class)->call('show', lead: $lead->id, mode: 'first_project')->assertForbidden();
});

test('home tells admins what waits', function () {
    reviewEvent();
    connected(IntegrationKind::Meta)->update(['last_error' => 'Expired']);
    Livewire::actingAs(admin())->test(Home::class)->assertSee('Enquiries to review')->assertSee('Integrations with a problem');
    Livewire::actingAs(manager())->test(Home::class)->assertDontSee('Enquiries to review');
});
