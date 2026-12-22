<?php

use App\Actions\Leads\CloseLead;
use App\Actions\Leads\CreateLead;
use App\Domain\Leads\NextStep;
use App\Domain\Support\MasterData;
use App\Enums\FollowUpType;
use App\Enums\IntegrationKind;
use App\Enums\SystemStage;
use App\Enums\TemplatePurpose;
use App\Integrations\Mail\IncomingMail;
use App\Models\Booking;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\MasterDataOption;
use App\Models\Project;
use App\Models\Team;
use App\Models\Unit;
use App\Models\UnitConfiguration;
use App\Models\User;
use App\Models\WhatsAppTemplate;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Fortify;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;
use Webklex\PHPIMAP\Message;

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Browser');
pest()->extend(TestCase::class)->in('Unit');

function admin(): User
{
    return User::factory()->admin()->create();
}

function manager(): User
{
    return User::factory()->manager()->create();
}

function executive(): User
{
    return User::factory()->executive()->create();
}

/** The current code an authenticator app would show for this person. */
function oneTimeCode(User $user): string
{
    $google = new Google2FA;

    return $google->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->two_factor_secret));
}

/** @return array{0: User, 1: User} a manager and an executive in their team */
function managerWithExecutive(): array
{
    $manager = manager();

    return [$manager, User::factory()->executive(Team::factory()->managedBy($manager)->create())->create()];
}

function option(string $key): MasterDataOption
{
    return app(MasterData::class)->option($key);
}

function source(string $key = 'walk_in'): LeadSource
{
    return LeadSource::firstWhere('system_key', $key);
}

function callAt(string|CarbonImmutable $when, string $title = 'Call back'): NextStep
{
    return new NextStep(FollowUpType::Call, CarbonImmutable::parse($when), $title);
}

/** @param  array<string, mixed>  $data */
function enquire(array $data = [], ?User $actor = null, ?NextStep $next = null): Lead
{
    return app(CreateLead::class)->handle($data + ['name' => 'Prem Kumar', 'mobile' => '98400 12345', 'source_id' => source()->id, 'project_id' => null, 'budget_max' => 4_500_000], $next, $actor);
}

/** The titles on a lead's timeline, oldest first. @return list<string> */
function timelineOf(Lead $lead): array
{
    return $lead->activities()->orderBy('id')->pluck('title')->all();
}

/** A selling project with one 2 BHK type (1,000 sq ft at ₹4,000) and these units. */
function projectWithUnits(string ...$numbers): Project
{
    $type = UnitConfiguration::factory()->create();

    foreach ($numbers as $number) {
        Unit::factory()->of($type)->create(['number' => $number]);
    }

    return $type->project;
}

/** @param  array<string, mixed>  $data */
function book(Lead $lead, array $data = [], ?User $actor = null): Booking
{
    app(CloseLead::class)->handle($lead, SystemStage::Won, $data + ['agreement_value' => 4_000_000, 'booking_amount' => 200_000, 'booked_on' => today()->toDateString()], $actor ?? $lead->owner);

    return Booking::where('lead_id', $lead->id)->sole();
}

/**
 * A connection that is switched on, with made-up keys.
 *
 * @param  array<string, mixed>  $settings
 */
function connected(IntegrationKind $kind, array $settings = []): Integration
{
    $integration = Integration::of($kind);
    $integration->update([
        'is_enabled' => true, 'connected_at' => now(),
        'credentials' => ['secret' => 'website-secret', 'app_secret' => 'app-secret', 'access_token' => 'token', 'verify_token' => 'verify-me', 'password' => 'mail-password'],
        'settings' => $settings + ['page_id' => '10001', 'phone_number_id' => '20002', 'business_account_id' => '30003', 'host' => 'mail.example.com', 'username' => 'leads@example.com'],
    ]);

    return $integration;
}

/** A saved sample email, read the way the mailbox reads it. */
function sampleMail(string $name): IncomingMail
{
    return IncomingMail::fromMessage(Message::fromFile(base_path("tests/Fixtures/emails/{$name}.eml")));
}

/** @param  array<string, mixed>  $payload */
function signedWebhook(string $source, array $payload, string $secret = 'app-secret'): TestResponse
{
    $body = (string) json_encode($payload);

    return test()->call('POST', "/webhooks/{$source}", server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, $secret)], content: $body);
}

/** @param  array<string, mixed>  $message */
function whatsAppFrom(string $from, array $message = [], string $name = 'Nisha P'): TestResponse
{
    return signedWebhook('whatsapp', ['entry' => [['changes' => [['field' => 'messages', 'value' => [
        'metadata' => ['phone_number_id' => '20002'], 'contacts' => [['wa_id' => $from, 'profile' => ['name' => $name]]],
        'messages' => [$message + ['id' => 'wamid.'.uniqid(), 'from' => $from, 'timestamp' => (string) now()->getTimestamp(), 'type' => 'text', 'text' => ['body' => 'Is the 2 BHK available?']]],
    ]]]]]]);
}

/** @param  array<string, mixed>  $data */
function template(TemplatePurpose $purpose, array $data = []): WhatsAppTemplate
{
    return WhatsAppTemplate::create($data + ['name' => $purpose->value.'_one', 'language' => 'en', 'status' => 'APPROVED', 'body' => 'Hello {{1}}', 'purpose' => $purpose, 'variables' => [array_key_first($purpose->variables())]]);
}

/**
 * An uploaded Excel file with these sheets of rows.
 *
 * @param  array<string, list<list<mixed>>>  $sheets
 */
function workbook(array $sheets, string $name = 'leads.xlsx'): UploadedFile
{
    $book = new Spreadsheet;
    $book->removeSheetByIndex(0);

    foreach ($sheets as $title => $rows) {
        $book->createSheet()->setTitle($title)->fromArray($rows, null, 'A1', true);
    }

    $path = tempnam(sys_get_temp_dir(), 'book').'.xlsx';
    (new Xlsx($book))->save($path);
    $book->disconnectWorksheets();

    return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
}

/** Four months of made-up leads, seen from 20/03/2027. */
function demoMonth(): void
{
    test()->travelTo(CarbonImmutable::parse('2027-03-20 15:30'));
    app()->call([app(DemoSeeder::class), 'run']);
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

function leadgen(string $id = '555', string $secret = 'app-secret')
{
    return signedWebhook('meta', ['object' => 'page', 'entry' => [['id' => '10001', 'changes' => [['field' => 'leadgen', 'value' => ['leadgen_id' => $id, 'form_id' => '777', 'page_id' => '10001', 'created_time' => now()->getTimestamp()]]]]]], $secret);
}
