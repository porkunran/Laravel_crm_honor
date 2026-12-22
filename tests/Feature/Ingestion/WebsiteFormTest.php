<?php

use App\Enums\EventOutcome;
use App\Enums\EventStatus;
use App\Enums\IntegrationKind;
use App\Models\Customer;
use App\Models\InboundEvent;
use App\Models\Lead;
use App\Models\ProjectAlias;
use Illuminate\Testing\TestResponse;

function postForm(array $form, ?int $time = null, string $secret = 'website-secret'): TestResponse
{
    $time ??= now()->getTimestamp();
    $body = (string) json_encode($form);

    return test()->call('POST', '/api/leads', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_TIMESTAMP' => (string) $time, 'HTTP_X_SIGNATURE' => 'sha256='.hash_hmac('sha256', "{$time}.{$body}", $secret)], content: $body);
}

const FORM = ['id' => 'web-1', 'form' => 'Brochure form', 'name' => 'Nisha P', 'mobile' => '98400 12345', 'email' => 'nisha@example.com', 'bhk' => '2', 'budget' => '45 L - 60 L', 'location' => 'Perungudi', 'message' => 'Call after 5', 'whatsapp_consent' => 'yes'];

test('a signed form becomes a complete lead with its source and form name', function () {
    connected(IntegrationKind::Website);
    $project = projectWithUnits('A101');

    postForm(FORM + ['project' => $project->name])->assertStatus(202);

    $lead = Lead::sole();
    expect($lead->source->system_key)->toBe('website')->and($lead->form_name)->toBe('Brochure form')->and($lead->project_id)->toBe($project->id)
        ->and($lead->requirement->budget_min)->toBe(4_500_000)->and($lead->requirement->budget_max)->toBe(6_000_000)->and($lead->requirement->localities)->toHaveCount(1)
        ->and($lead->nextFollowUp)->not->toBeNull()->and($lead->first_response_due_at)->not->toBeNull()
        ->and($lead->customer->primary_phone)->toBe('+919840012345')->and($lead->customer->agreedToWhatsApp())->toBeTrue();
    expect(InboundEvent::sole())->status->toBe(EventStatus::Processed)->outcome->toBe(EventOutcome::NewLead)->lead_id->toBe($lead->id);
});

test('the same form sent twice is one enquiry', function () {
    connected(IntegrationKind::Website);
    postForm(FORM)->assertStatus(202);
    postForm(FORM)->assertStatus(202);

    expect(InboundEvent::count())->toBe(1)->and(Lead::count())->toBe(1);
});

test('a second enquiry of an open customer joins their lead', function () {
    connected(IntegrationKind::Website);
    postForm(FORM);
    postForm(['id' => 'web-2', 'message' => 'Any news?'] + FORM);

    expect(Lead::count())->toBe(1)->and(Customer::count())->toBe(1)->and(InboundEvent::latest('id')->first()->outcome)->toBe(EventOutcome::AddedToLead);
});

test('a wrong signature, an old request and a switched-off source are refused', function () {
    postForm(FORM)->assertStatus(503);
    connected(IntegrationKind::Website);
    postForm(FORM, secret: 'guess')->assertStatus(401);
    postForm(FORM, now()->subMinutes(6)->getTimestamp())->assertStatus(401);
    $this->postJson('/api/leads', FORM)->assertStatus(401);
    postForm(['one', 'two'])->assertStatus(422);

    expect(InboundEvent::count())->toBe(0);
});

test('a form without a usable number waits for review and is not lost', function (array $change, string $problem) {
    connected(IntegrationKind::Website);
    admin();
    postForm($change + FORM)->assertStatus(202);

    expect(Lead::count())->toBe(0)->and(InboundEvent::sole())->status->toBe(EventStatus::Review)->problem->toContain($problem);
    $this->assertDatabaseCount('notifications', 1);
})->with([[['mobile' => ''], 'Mobile number missing'], [['mobile' => '12345'], 'not a mobile number'], [['name' => ''], 'Name missing']]);

test('an unknown project is kept in the message and flagged; an alias finds it', function () {
    connected(IntegrationKind::Website);
    $project = projectWithUnits('A101');
    postForm(['project' => 'Skyline Phase Two'] + FORM);

    $lead = Lead::sole();
    expect($lead->project_id)->toBeNull()->and($lead->project_unknown)->toBeTrue()->and($lead->message)->toContain('Skyline Phase Two')->and($lead->missingDetails())->toContain('project');

    ProjectAlias::create(['project_id' => $project->id, 'alias' => 'Skyline Phase Two', 'alias_key' => 'skylinephasetwo']);
    postForm(['id' => 'web-3', 'mobile' => '98400 99999', 'project' => 'Skyline Phase Two'] + FORM);
    expect(Lead::latest('id')->first()->project_id)->toBe($project->id);
});

test('do-not-contact customers go to review instead of getting a lead', function () {
    connected(IntegrationKind::Website);
    Customer::factory()->create(['primary_phone' => '+919840012345', 'do_not_contact_at' => now()]);
    postForm(FORM);

    expect(Lead::count())->toBe(0)->and(InboundEvent::sole()->status)->toBe(EventStatus::Review);
});

test('raw content is stored encrypted', function () {
    connected(IntegrationKind::Website);
    postForm(FORM);

    expect(DB::table('inbound_events')->value('payload'))->not->toContain('Nisha');
    expect(DB::table('integrations')->value('credentials'))->not->toContain('website-secret');
});
