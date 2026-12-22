<?php

use App\Actions\Integrations\CleanUpInbox;
use App\Actions\Integrations\RefreshLeadForms;
use App\Actions\Integrations\ResolveInboundEvent;
use App\Actions\Integrations\SaveLeadForm;
use App\Enums\EventOutcome;
use App\Enums\EventStatus;
use App\Enums\IntegrationKind;
use App\Integrations\Pipeline\IngestInboundEvent;
use App\Models\InboundEvent;
use App\Models\Lead;
use App\Models\LeadForm;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Queue;

function leadgen(string $id = '555', string $secret = 'app-secret')
{
    return signedWebhook('meta', ['object' => 'page', 'entry' => [['id' => '10001', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => $id, 'form_id' => '777', 'page_id' => '10001', 'created_time' => now()->getTimestamp()]]]]]], $secret);
}

/** @param  array<string, string>  $answers */
function metaAnswers(array $answers = [], array $lead = []): void
{
    $answers += ['full_name' => 'Divya R', 'phone_number' => '+919840088888', 'email' => 'divya@example.com', 'which_flat_size?' => '2_bhk', 'your_budget' => '45_lakh_-_60_lakh', 'when_do_you_plan_to_buy?' => 'in_3_months'];
    Http::fake([
        '*/555?*' => Http::response($lead + ['id' => '555', 'form_id' => '777', 'platform' => 'fb', 'campaign_name' => 'December offer', 'field_data' => collect($answers)->map(fn ($value, $name) => ['name' => $name, 'values' => [$value]])->values()->all()]),
        '*/777?*' => Http::response(['id' => '777', 'name' => 'OMR brochure', 'questions' => collect($answers)->keys()->map(fn ($key) => ['key' => $key, 'label' => str($key)->headline()->value()])->all()]),
    ]);
}

test('Meta can check the webhook address, only with our token', function () {
    connected(IntegrationKind::Meta);
    $this->get('/webhooks/meta?hub.mode=subscribe&hub.verify_token=verify-me&hub.challenge=42')->assertOk()->assertSee('42');
    $this->get('/webhooks/meta?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=42')->assertForbidden();
    $this->get('/webhooks/whatsapp?hub.mode=subscribe&hub.verify_token=&hub.challenge=42')->assertForbidden();
});

test('a lead ad is fetched by its ID and becomes a lead of the form\'s project', function () {
    $integration = connected(IntegrationKind::Meta);
    $project = projectWithUnits('A101');
    LeadForm::create(['integration_id' => $integration->id, 'external_id' => '777', 'name' => 'OMR brochure', 'project_id' => $project->id]);
    metaAnswers();
    leadgen()->assertOk();

    $lead = Lead::sole();
    expect($lead->source->system_key)->toBe('facebook_ad')->and($lead->form_name)->toBe('OMR brochure')->and($lead->project_id)->toBe($project->id)->and($lead->customer->name)->toBe('Divya R')
        ->and($lead->requirement->budget_max)->toBe(6_000_000)->and($lead->message)->toContain('in 3 months')->toContain('December offer');
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer token') && $request['appsecret_proof'] === hash_hmac('sha256', 'token', 'app-secret'));
});

test('an Instagram lead has its own source, and a new form is fetched by itself', function () {
    connected(IntegrationKind::Meta);
    metaAnswers(lead: ['platform' => 'ig']);
    leadgen();

    expect(Lead::sole()->source->system_key)->toBe('instagram_ad')->and(LeadForm::sole()->name)->toBe('OMR brochure');
});

test('an admin\'s question mapping decides what an answer fills', function () {
    $integration = connected(IntegrationKind::Meta);
    $form = LeadForm::create(['integration_id' => $integration->id, 'external_id' => '777', 'name' => 'OMR', 'questions' => [['key' => 'q1', 'label' => 'Reach me at'], ['key' => 'phone_number', 'label' => 'Phone']]]);
    app(SaveLeadForm::class)->handle($form, ['field_map' => ['q1' => 'mobile', 'phone_number' => 'message']], admin());
    metaAnswers(['q1' => '9840000001', 'phone_number' => '9840000002']);
    leadgen();

    expect(Lead::sole()->customer->primary_phone)->toBe('+919840000001');
});

test('first and last name are put together', function () {
    $integration = connected(IntegrationKind::Meta);
    Http::fake(['*/555?*' => Http::response(['form_id' => '777', 'platform' => 'fb', 'field_data' => [['name' => 'first_name', 'values' => ['Divya']], ['name' => 'last_name', 'values' => ['Rao']], ['name' => 'phone_number', 'values' => ['9840088888']]]])]);
    LeadForm::create(['integration_id' => $integration->id, 'external_id' => '777', 'name' => 'OMR']);
    leadgen();
    expect(Lead::sole()->customer->name)->toBe('Divya Rao');
});

test('a wrong signature is refused and a repeated webhook counts once', function () {
    connected(IntegrationKind::Meta);
    metaAnswers();
    leadgen(secret: 'guess')->assertForbidden();
    expect(InboundEvent::count())->toBe(0);
    leadgen()->assertOk();
    leadgen()->assertOk();
    expect(InboundEvent::count())->toBe(1)->and(Lead::count())->toBe(1);
});

test('a test lead proves the connection without making a lead', function () {
    connected(IntegrationKind::Meta);
    metaAnswers(['full_name' => '<test lead: dummy data for full_name>']);
    leadgen();
    expect(Lead::count())->toBe(0)->and(InboundEvent::sole()->outcome)->toBe(EventOutcome::Test);
});

test('a switched-off form brings in nothing', function () {
    $integration = connected(IntegrationKind::Meta);
    LeadForm::create(['integration_id' => $integration->id, 'external_id' => '777', 'name' => 'Old', 'is_active' => false]);
    metaAnswers();
    leadgen();
    expect(Lead::count())->toBe(0)->and(InboundEvent::sole()->status)->toBe(EventStatus::Ignored);
});

test('an expired token puts the lead in review, tells the admins, and it comes in after a new token', function () {
    $integration = connected(IntegrationKind::Meta);
    $admin = admin();
    Http::fake(['*' => Http::sequence()->push(['error' => ['code' => 190, 'message' => 'expired']], 400)
        ->push(['form_id' => '777', 'platform' => 'fb', 'field_data' => [['name' => 'full_name', 'values' => ['Divya']], ['name' => 'phone_number', 'values' => ['9840088888']]]])
        ->push(['id' => '777', 'name' => 'OMR', 'questions' => []])]);
    leadgen();
    expect(InboundEvent::sole()->status)->toBe(EventStatus::Review)->and($integration->fresh()->last_error)->toContain('expired')->and($admin->notifications()->count())->toBe(2);

    app(ResolveInboundEvent::class)->tryAgain(InboundEvent::sole());
    expect(Lead::count())->toBe(1)->and($integration->fresh()->last_error)->toBeNull();
});

test('when Meta is down the job is tried again, and ends in review if it never answers', function () {
    connected(IntegrationKind::Meta);
    Queue::fake();
    Http::fake(['*' => Http::response('', 500)]);
    leadgen()->assertOk();
    $event = InboundEvent::sole();
    $job = new IngestInboundEvent($event->id);

    expect(fn () => app()->call([$job, 'handle']))->toThrow('Meta refused the request');
    expect($event->fresh()->status)->toBe(EventStatus::Received);
    $job->failed(null);
    expect($event->fresh()->status)->toBe(EventStatus::Review);
});

test('refreshing the forms keeps what the admin chose', function () {
    $integration = connected(IntegrationKind::Meta);
    $project = projectWithUnits('A101');
    LeadForm::create(['integration_id' => $integration->id, 'external_id' => '777', 'name' => 'Old name', 'project_id' => $project->id]);
    Http::fake(['*/leadgen_forms*' => Http::response(['data' => [['id' => '777', 'name' => 'New name', 'questions' => [['key' => 'full_name', 'label' => 'Name']]], ['id' => '778', 'name' => 'Second']]])]);

    expect(app(RefreshLeadForms::class)->handle($integration))->toBe(2);
    expect(LeadForm::firstWhere('external_id', '777'))->name->toBe('New name')->project_id->toBe($project->id);
});

test('raw content is forgotten on time and lost jobs are picked up', function () {
    $integration = connected(IntegrationKind::Meta);
    $make = fn (string $id, EventStatus $status, int $days) => InboundEvent::create(['integration_id' => $integration->id, 'external_id' => $id, 'payload' => ['leadgen_id' => $id], 'status' => $status, 'received_at' => now()->subDays($days)]);
    $make('old', EventStatus::Processed, 181);
    $make('recent', EventStatus::Processed, 179);
    $make('ignored', EventStatus::Ignored, 31);
    $make('review', EventStatus::Review, 400);
    app(CleanUpInbox::class)->handle();
    expect(InboundEvent::whereNull('payload')->pluck('external_id')->all())->toBe(['old', 'ignored']);

    Queue::fake();
    $lost = $make('lost', EventStatus::Received, 0);
    InboundEvent::whereKey($lost->id)->update(['updated_at' => now()->subMinutes(11)]);
    app(CleanUpInbox::class)->requeueLost();
    Queue::assertPushed(IngestInboundEvent::class, 1);
});
