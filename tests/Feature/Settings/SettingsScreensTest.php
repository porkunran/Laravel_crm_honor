<?php

use App\Actions\Settings\SaveMasterDataOption;
use App\Domain\Support\Settings;
use App\Enums\LocalityType;
use App\Enums\StagePhase;
use App\Enums\SystemStage;
use App\Livewire\Settings\AuditLog;
use App\Livewire\Settings\General;
use App\Livewire\Settings\Lists;
use App\Livewire\Settings\Locations;
use App\Models\Locality;
use App\Models\MasterDataGroup;
use App\Models\MasterDataOption;
use Livewire\Livewire;

function group(string $key): MasterDataGroup
{
    return MasterDataGroup::firstWhere('key', $key);
}

test('managers and executives cannot open settings screens', function (string $role, string $path) {
    $this->actingAs($role())->get($path)->assertForbidden();
})->with(['manager', 'executive'])->with(['/settings', '/settings/lists', '/settings/lists/lost_reason', '/settings/locations', '/settings/audit', '/styleguide']);

test('an admin can open every screen', function (string $path) {
    $this->actingAs(admin())->get($path)->assertOk();
})->with(['/', '/people', '/teams', '/security', '/settings', '/settings/lists', '/settings/lists/lost_reason', '/settings/locations', '/settings/audit', '/styleguide']);

test('losing admin rights stops an open screen', function (string $screen) {
    $admin = admin();
    $open = Livewire::actingAs($admin)->test($screen);
    $admin->syncRoles(['executive']);

    $open->call('save')->assertForbidden();
})->with([General::class, Lists::class, Locations::class]);

test('settings are saved, used and recorded', function () {
    Livewire::actingAs(admin())->test(General::class)
        ->set('values.security_idle_minutes', 200)->assertHasErrors('values.security_idle_minutes')
        ->call('save')->assertHasErrors()->assertSet('showErrorSummary', true)
        ->set('values.security_idle_minutes', 45)->set('values.support_contact', 'Office')->call('save')->assertHasNoErrors();

    expect(app(Settings::class)->integer('security.idle_minutes'))->toBe(45)
        ->and(app(Settings::class)->string('support.contact'))->toBe('Office');
    $this->assertDatabaseHas('activity_log', ['log_name' => 'settings', 'description' => 'Changed settings']);
});

test('an option is added, renamed and hidden', function () {
    $screen = Livewire::actingAs(admin())->test(Lists::class, ['group' => group('lost_reason')])
        ->call('create')->set(['label' => 'Parking', 'colour' => 'warning'])->call('save')->assertHasNoErrors();
    $option = MasterDataOption::firstWhere('label', 'Parking');

    $screen->call('edit', $option->id)->set('label', 'Parking not enough')->call('save')->assertHasNoErrors();
    $screen->call('create')->set('label', 'Parking not enough')->call('save')->assertHasErrors('label');
    $screen->call('setActive', $option->id, false);

    expect($option->fresh()->label)->toBe('Parking not enough')->and($option->fresh()->is_active)->toBeFalse();
});

test('a new stage must say what it means', function () {
    $screen = Livewire::actingAs(admin())->test(Lists::class)->call('create')->set('label', 'Second visit')->call('save')->assertHasErrors('system_meaning');

    $screen->set('system_meaning', SystemStage::VisitDone->value)->call('save')->assertHasNoErrors();
    expect(MasterDataOption::firstWhere('label', 'Second visit')->phase)->toBeInstanceOf(StagePhase::class);
});

test('built-in options can be renamed but not hidden or given another meaning', function () {
    $won = MasterDataOption::where('system_meaning', SystemStage::Won)->sole();
    $screen = Livewire::actingAs(admin())->test(Lists::class);

    $screen->call('setActive', $won->id, false)->assertDispatched('snackbar', type: 'warning');
    $screen->call('edit', $won->id)->set(['label' => 'Booked', 'system_meaning' => SystemStage::Lost->value])->call('save')->assertHasNoErrors();

    expect($won->fresh()->is_active)->toBeTrue()->and($won->fresh()->label)->toBe('Booked')->and($won->fresh()->system_meaning)->toBe(SystemStage::Won);
});

test('options cannot be added to lists the CRM acts on', function () {
    Livewire::actingAs(admin())->test(Lists::class, ['group' => group('call_status')])->set('label', 'Extra')->call('save')->assertForbidden();

    app(SaveMasterDataOption::class)->handle(group('call_status'), null, ['label' => 'Extra']);
})->throws(LogicException::class);

test('options move up and down and stop at the ends', function () {
    $group = group('lost_reason');
    [$first, $second] = $group->options()->pluck('id')->all();
    $screen = Livewire::actingAs(admin())->test(Lists::class, ['group' => $group]);

    $screen->call('move', $first, 1);
    expect($group->options()->pluck('id')->take(2)->all())->toBe([$second, $first]);
    $screen->call('move', $second, -1);
    expect($group->options()->pluck('id')->first())->toBe($second);
});

test('an option of another list cannot be changed from this one', function () {
    Livewire::actingAs(admin())->test(Lists::class, ['group' => group('lost_reason')])
        ->call('move', group('stage')->options()->value('id'), 1)->assertNotFound();
});

test('corridors and localities are added, edited, hidden and found', function () {
    $screen = Livewire::actingAs(admin())->test(Locations::class)->call('create')->set('name', 'Test corridor')->call('save')->assertHasNoErrors();
    $corridor = Locality::firstWhere('name', 'Test corridor');
    expect($corridor->type)->toBe(LocalityType::Corridor);

    $screen->call('create', $corridor->id)->set(['name' => 'Testpuram', 'aliases' => 'Testpur, Test Puram'])->call('save')->assertHasNoErrors();
    $locality = Locality::firstWhere('name', 'Testpuram');
    expect($locality->parent_id)->toBe($corridor->id)->and($locality->type)->toBe(LocalityType::Locality)->and($locality->aliases)->toBe(['Testpur', 'Test Puram']);

    $screen->call('create', $corridor->id)->set('name', 'Testpuram')->call('save')->assertHasErrors('name');
    $screen->set('parent_id', null)->set('name', 'Elsewhere')->call('save')->assertHasErrors('parent_id');

    $screen->set('search', 'Testpur')->assertSee('Testpuram')->assertDontSee('Adyar');
    $screen->call('setActive', $locality->id, false);
    expect($locality->fresh()->is_active)->toBeFalse();
});

test('the audit log shows changes and filters them', function () {
    $admin = admin();
    $this->actingAs($admin);
    $user = executive();
    $user->update(['name' => 'Changed Name']);
    activity('auth')->causedBy($admin)->log('Signed in');

    $screen = Livewire::test(AuditLog::class)->assertSee('Changed Name')->assertSee('Signed in');
    $screen->set('area', 'auth')->assertViewHas('entries', fn ($entries) => $entries->total() === 1);
    $screen->set('area', '')->set('person', (string) $user->id)->assertSee('Nothing recorded');
    $screen->set('person', '')->set('from', now()->addDay()->toDateString())->assertSee('Nothing recorded');
    $screen->set('from', 'rubbish')->assertSee('Signed in');
});

test('matching points must add up to 100, and report settings are checked', function () {
    Livewire::actingAs(admin())->test(General::class)->assertSee('Report emails')
        ->set('values.matching_weight_budget', 30)->call('save')->assertHasErrors('values.matching_weight_location')->assertSee('They are 105 now')
        ->set('values.matching_weight_location', 25)->set('values.reports_daily_time', '8.30')->call('save')->assertHasErrors('values.reports_daily_time')->assertHasNoErrors('values.matching_weight_location')
        ->set('values.reports_daily_time', '07:45')->set('values.reports_daily_to', 'the world')->call('save')->assertHasErrors('values.reports_daily_to')
        ->set('values.reports_daily_to', 'admins')->set('values.reports_extra_emails', 'not an email')->call('save')->assertHasErrors('values.reports_extra_emails')
        ->set('values.reports_extra_emails', 'a@example.com, b@example.com')->call('save')->assertHasNoErrors();

    expect(app(Settings::class)->integer('matching.weight_budget'))->toBe(30)->and(app(Settings::class)->string('reports.daily_time'))->toBe('07:45');
});
