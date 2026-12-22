<?php

use App\Enums\EventStatus;
use App\Enums\IntegrationKind;
use App\Integrations\Http\FormToken;
use App\Livewire\Integrations\HostedForm;
use App\Livewire\Integrations\Index;
use App\Models\InboundEvent;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Project;
use Illuminate\Http\Client\Request;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

const ENQUIRY = ['name' => 'Nisha P', 'mobile' => '98400 12345', 'email' => 'nisha@example.com', 'budget' => '45 L to 60 L', 'message' => 'Call after 5', 'form' => 'Home page', 'page' => 'https://homes.example/omr', 'campaign' => 'december'];

/** Opens the form, waits like a person, and sends it. */
function sendEnquiry(array $change = [], int $seconds = 20, ?string $token = null): TestResponse
{
    $token ??= FormToken::make('website-secret');
    test()->travel($seconds)->seconds();

    return test()->post('/enquiry-form', $change + ENQUIRY + ['token' => $token]);
}

test('the form can be shown in other websites and offers only projects open for enquiries', function () {
    connected(IntegrationKind::Website);
    $project = projectWithUnits('A101');
    Project::factory()->create(['name' => 'Secret Draft', 'is_draft' => true]);

    $page = $this->get('/enquiry-form?project='.urlencode($project->name))->assertOk()->assertSee($project->name)->assertDontSee('Secret Draft')->assertHeaderMissing('X-Frame-Options')->assertDontSee('cf-turnstile');
    expect($page->getContent())->toMatch('/<option value="'.preg_quote(e($project->name), '/').'"\s+selected/')->and($page->headers->getCookies())->toBe([]);
    $this->get('/login')->assertHeader('X-Frame-Options', 'DENY');
});

test('a sent form becomes a live lead with its form name, project and page', function () {
    connected(IntegrationKind::Website);
    $project = projectWithUnits('A101');
    sendEnquiry(['project' => $project->name])->assertOk()->assertSee('We have your enquiry');

    $lead = Lead::sole();
    expect($lead->form_name)->toBe('Home page')->and($lead->source->system_key)->toBe('website')->and($lead->project_id)->toBe($project->id)->and($lead->requirement->budget_max)->toBe(6_000_000)
        ->and($lead->first_response_due_at)->not->toBeNull()->and($lead->message)->toContain('Call after 5')->toContain('homes.example/omr')->toContain('december')->and($lead->customer->agreedToWhatsApp())->toBeFalse();
});

test('mistakes are explained and nothing typed is lost', function (array $change, string $message) {
    connected(IntegrationKind::Website);
    projectWithUnits('A101');
    sendEnquiry($change)->assertStatus(422)->assertSee($message)->assertSee('Call after 5');
    expect(InboundEvent::count())->toBe(0);
})->with([[['name' => ''], 'Enter your name'], [['mobile' => '98400'], 'Enter a 10-digit mobile number'], [['email' => 'nisha@'], 'Enter an email like'], [['budget' => 'cheap'], 'Enter an amount like 45 L'], [['project' => 'Nowhere'], 'Choose a project from the list']]);

test('a number from abroad is accepted', function () {
    connected(IntegrationKind::Website);
    sendEnquiry(['mobile' => '+1 415 555 2671'])->assertOk();
    expect(Lead::sole()->customer->primary_phone)->toBe('+14155552671');
});

test('sending needs our signature, at human speed, within a day', function () {
    connected(IntegrationKind::Website);
    $ask = 'press Send once more';
    sendEnquiry(token: FormToken::make('guess'))->assertStatus(422)->assertSee($ask);
    sendEnquiry(token: 'x')->assertStatus(422);
    sendEnquiry(seconds: 1)->assertStatus(422)->assertSee($ask);
    sendEnquiry(seconds: 90_000)->assertStatus(422)->assertSee($ask);
    $this->post('/enquiry-form', ENQUIRY + ['token' => ['a']])->assertStatus(422);
    expect(InboundEvent::count())->toBe(0);
});

test('pressing Send twice is one enquiry, a corrected form comes in too', function () {
    connected(IntegrationKind::Website);
    $token = FormToken::make('website-secret');
    sendEnquiry(token: $token)->assertOk();
    sendEnquiry(token: $token)->assertOk();
    expect(InboundEvent::count())->toBe(1);
    sendEnquiry(['message' => 'Call after 6'], token: $token)->assertOk();
    expect(InboundEvent::count())->toBe(2)->and(Lead::count())->toBe(1);
});

test('a filled-in hidden field makes no lead but stays visible under Ignored', function () {
    connected(IntegrationKind::Website);
    sendEnquiry(['fax_number' => '123'])->assertOk()->assertSee('We have your enquiry');
    expect(Lead::count())->toBe(0)->and(InboundEvent::sole())->status->toBe(EventStatus::Ignored)->problem->toContain('spam');
});

test('one visitor can\'t flood the CRM', function () {
    connected(IntegrationKind::Website);
    $this->freezeTime();
    $tokens = array_map(fn () => FormToken::make('website-secret'), range(1, 11));
    $this->travel(10)->seconds();
    foreach ($tokens as $index => $token) {
        $last = $this->post('/enquiry-form', ['mobile' => '98400123'.(10 + $index), 'token' => $token] + ENQUIRY);
    }
    $last->assertStatus(429)->assertSee('Too many enquiries')->assertSee('Call after 5');
    expect(InboundEvent::count())->toBe(10);
});

test('with Turnstile a robot is stopped, and an outage of Cloudflare loses nobody', function () {
    $integration = connected(IntegrationKind::Website, ['turnstile_site_key' => 'site-key']);
    $integration->update(['credentials' => ['turnstile_secret_key' => 'turn-secret'] + $integration->credentials]);
    $this->get('/enquiry-form')->assertSee('data-sitekey="site-key"', false);
    sendEnquiry()->assertStatus(422)->assertSee('not a robot');

    Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false, 'error-codes' => ['invalid-input-response']])->push(['success' => true])->push('', 500)]);
    sendEnquiry(['cf-turnstile-response' => 'bad'])->assertStatus(422);
    expect(Lead::count())->toBe(0);
    sendEnquiry(['cf-turnstile-response' => 'good'])->assertOk();
    sendEnquiry(['cf-turnstile-response' => 'good', 'mobile' => '9840099999'])->assertOk();
    expect(Lead::count())->toBe(2);
    Http::assertSent(fn (Request $request) => $request['secret'] === 'turn-secret');
});

test('switched off, the form says so', function () {
    $this->get('/enquiry-form')->assertStatus(503)->assertSee('closed at the moment');
    $this->post('/enquiry-form', ENQUIRY)->assertStatus(503);
});

test('admins copy a safe line for their website; others can\'t see it', function () {
    connected(IntegrationKind::Website);
    $project = projectWithUnits('A101');
    Livewire::actingAs(admin())->test(HostedForm::class)->set('form', 'Home "page"><b>')->set('project', $project->name)
        ->assertViewHas('script', fn (string $line) => str_contains($line, 'data-form="Home &quot;page&quot;&gt;&lt;b&gt;"') && str_contains($line, '/enquiry-form.js') && str_contains($line, 'data-project='))
        ->assertViewHas('iframe', fn (string $line) => ! str_contains($line, '<b>') && str_contains($line, '/enquiry-form?form='));
    Livewire::actingAs(manager())->test(HostedForm::class)->assertForbidden();
});

test('Turnstile keys are optional but come as a pair, and a wrong secret is noticed', function () {
    Http::fake(['*/api/leads' => Http::response(['message' => 'x'], 422), 'challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false, 'error-codes' => ['invalid-input-secret']])->push(['success' => false, 'error-codes' => ['invalid-input-response']])]);
    Livewire::actingAs(admin())->test(Index::class)->call('connect', 'website')->call('save')->assertHasNoErrors()
        ->set('values.turnstile_site_key', 'site-key')->call('save')->assertHasErrors('values.turnstile_secret_key')
        ->set('values.turnstile_secret_key', 'turn-secret')->call('save')->assertHasErrors('connection')->call('save')->assertHasNoErrors();
    expect(Integration::of(IntegrationKind::Website)->credential('turnstile_secret_key'))->toBe('turn-secret');
});
