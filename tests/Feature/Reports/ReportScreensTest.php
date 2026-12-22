<?php

use App\Domain\Reports\Period;
use App\Domain\Reports\RecordLink;
use App\Domain\Reports\ReportScope;
use App\Enums\IntegrationKind;
use App\Enums\Measure;
use App\Livewire\Dashboard\Home;
use App\Livewire\Reports\Growth;
use App\Livewire\Reports\Records;
use App\Livewire\Reports\WinLoss;
use App\Models\Integration;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Queries\GrowthReport;
use App\Queries\Metrics;
use App\Queries\WinLossReport;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

function person(string $name): User
{
    return User::firstWhere('email', "{$name}@example.com");
}

test('home shows each role its own numbers and panels', function () {
    demoMonth();
    Integration::of(IntegrationKind::Meta)->update(['is_enabled' => true, 'last_error' => 'The token has expired']);
    $leads = fn (User $user) => app(Metrics::class)->total(ReportScope::for($user), Period::preset('this_month'))->get(Measure::Leads);

    Livewire::actingAs(admin())->test(Home::class)->assertSee(number_format($leads(admin())))->assertSee('Usual first response')->assertSee('Integrations with a problem')->assertSee('Last report email')->assertSee('Problem')->assertDontSee('Set up your team');
    Livewire::actingAs(person('manager'))->test(Home::class)->assertSee('Usual first response')->assertSee('Priya')->assertDontSee('Last report email');
    Livewire::actingAs(person('priya'))->test(Home::class)->assertSee('Contacted in time')->assertDontSee('Usual first response')->assertDontSee('Arjun')->assertDontSee('Last report email');
    expect($leads(person('priya')))->toBeLessThan($leads(admin()));
});

test('every number on home links to a list with as many rows', function () {
    demoMonth();
    $manager = person('manager');
    $period = Period::preset('this_month');
    $numbers = app(Metrics::class)->total(ReportScope::for($manager), $period);
    $this->actingAs($manager);

    foreach ([Measure::Leads, Measure::VisitsDone, Measure::Bookings, Measure::Lost] as $measure) {
        $url = RecordLink::to($measure, ReportScope::for($manager), $period);
        $this->get($url)->assertOk();
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        expect(Livewire::withQueryParams($query)->test(Records::class)->viewData('page')->total())->toBe($numbers->get($measure));
    }
});

test('the filters of home narrow its numbers', function () {
    demoMonth();
    $project = Project::firstWhere('name', 'Green Court');
    $screen = Livewire::actingAs(admin())->test(Home::class)->set('period', 'last_month');
    $all = $screen->viewData('cards')[0]['value'];
    $screen->set('project', (string) $project->id);

    expect((int) $screen->viewData('cards')[0]['value'])->toBeLessThan((int) $all)->toBeGreaterThan(0)
        ->and($screen->set('period', 'custom')->set('from', '2027-02-10')->set('to', '2027-02-10')->viewData('shown')->label())->toBe('10/02/2027')
        ->and($screen->set('period', 'nonsense')->set('from', 'x')->viewData('shown')->label())->toContain('03/2027');
});

test('the reports page shows a day, week or month and steps through them', function () {
    demoMonth();
    $screen = Livewire::actingAs(person('manager'))->test(Growth::class);

    expect($screen->viewData('period')->label())->toBe('01/03/2027 – 20/03/2027')->and($screen->viewData('before')->label())->toBe('01/02/2027 – 20/02/2027')
        ->and($screen->call('shift', -1)->viewData('period')->label())->toBe('February 2027')->and($screen->viewData('trend'))->toHaveCount(12)
        ->and($screen->set('compare', 'last_year')->viewData('before')->label())->toBe('February 2026')
        ->and($screen->set('tab', 'day')->viewData('period')->label())->toBe('19/03/2027')
        ->and($screen->set('tab', 'week')->viewData('period')->label())->toBe('15/03/2027 – 20/03/2027')->and($screen->viewData('trend'))->toHaveCount(12)
        ->and($screen->call('shift', 1)->viewData('period')->label())->toBe('15/03/2027 – 20/03/2027');
    Livewire::actingAs(person('priya'))->test(Growth::class)->assertOk()->assertDontSee('By executive');
});

test('win and loss is for managers, within their team', function () {
    demoMonth();
    $this->actingAs(person('priya'))->get('/reports/win-loss')->assertForbidden();
    $this->actingAs(person('manager'))->get('/reports/win-loss?period=last_month')->assertOk()->assertSee('Budget');

    foreach (array_keys(WinLossReport::SPLITS) as $split) {
        $screen = Livewire::actingAs(admin())->test(WinLoss::class)->set('period', 'last_month')->set('split', $split)->assertOk();
        expect(collect($screen->viewData('splits'))->sum('count'))->toBe($screen->viewData('total')->get(Measure::Lost));
    }

    $priya = person('priya');
    $other = User::factory()->executive()->create();
    $mine = Livewire::actingAs(person('manager'))->test(WinLoss::class)->set('person', (string) $other->id);
    expect($mine->viewData('total')->get(Measure::Leads))->toBe(0)
        ->and(app(GrowthReport::class)->total(ReportScope::for($priya), Period::preset('last_month'))->get(Measure::Lost))->toBeGreaterThan(0);
});

test('the list behind a number shows only what the viewer may see', function () {
    demoMonth();
    [$priya, $arjun] = [person('priya'), person('arjun')];
    $this->actingAs($priya)->get("/reports/records?measure=leads&from=2027-02-01&to=2027-02-28&person={$arjun->id}")->assertOk()->assertSee('Nothing');
    $this->get('/reports/records?measure=nonsense')->assertNotFound();
    $this->get('/reports/records?measure=leads&facts[drop]=1')->assertNotFound();
    $this->get('/reports/records?measure=leads&facts[reason]=1%20or%201')->assertNotFound();
});

test('a list can be exported by managers only, and is logged', function () {
    demoMonth();
    $url = '/reports/records/export?measure=lost&from=2027-02-01&to=2027-02-28';
    $this->actingAs(person('priya'))->get($url)->assertForbidden();

    $manager = person('manager');
    Lead::query()->visibleTo($manager)->where('created_at', '>=', '2027-02-01')->firstOrFail()->customer->update(['name' => '=HYPERLINK("http://x")']);
    $csv = $this->actingAs($manager)->get($url)->assertOk()->streamedContent();
    $all = $this->get('/reports/records/export?measure=leads&from=2027-02-01&to=2027-02-28')->streamedContent();
    $total = app(Metrics::class)->total(ReportScope::for($manager), Period::month(CarbonImmutable::parse('2027-02-01')));

    expect(substr_count(trim($csv), "\n"))->toBe($total->get(Measure::Lost))->and($all)->toContain("'=HYPERLINK")->not->toContain('"=HYPERLINK');
    $this->assertDatabaseHas('activity_log', ['log_name' => 'reports', 'event' => 'exported', 'causer_id' => $manager->id]);
});

test('a deleted lead leaves the lists', function () {
    demoMonth();
    $count = fn () => Livewire::actingAs(admin())->withQueryParams(['measure' => 'leads', 'from' => '2027-02-01', 'to' => '2027-02-28'])->test(Records::class)->viewData('page')->total();
    $before = $count();
    Lead::query()->whereBetween('created_at', ['2027-02-01', '2027-02-28'])->firstOrFail()->delete();

    expect($count())->toBe($before - 1);
});
