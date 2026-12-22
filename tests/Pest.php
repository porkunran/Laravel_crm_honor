<?php

use App\Actions\Leads\CreateLead;
use App\Domain\Leads\NextStep;
use App\Domain\Support\MasterData;
use App\Enums\FollowUpType;
use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\MasterDataOption;
use App\Models\Team;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Fortify;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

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
