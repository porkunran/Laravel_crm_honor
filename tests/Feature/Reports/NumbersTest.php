<?php

use App\Actions\Leads\AssignLead;
use App\Actions\Reports\RebuildDailyMetrics;
use App\Domain\Reports\Numbers;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\LeadFact;
use App\Enums\Measure;
use App\Models\Booking;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use App\Queries\GrowthReport;
use App\Queries\LeadFacts;
use App\Queries\Metrics;
use App\Queries\RecordList;
use App\Queries\WinLossReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** What the list behind a number adds up to. */
function listed(Measure $measure, ReportScope $scope, Period $period, array $facts = []): int
{
    $records = app(RecordList::class)->get($measure, $scope, $period, $facts);

    return $measure === Measure::BookingValue ? (int) $records->withoutEagerLoads()->reorder()->sum('bookings.agreement_value') : $records->count();
}

test('every report total equals its list, for each role, filter and period of a test month', function () {
    demoMonth();
    $priya = User::firstWhere('email', 'priya@example.com');
    $manager = User::firstWhere('email', 'manager@example.com');
    $project = Project::firstWhere('name', 'Green Court')->id;
    $periods = [Period::month(CarbonImmutable::parse('2027-02-10')), Period::month(today()->toImmutable()), Period::week(today()->toImmutable()), Period::day(CarbonImmutable::parse('2027-02-17')), Period::preset('today')];
    $scopes = ['company' => ReportScope::company(), 'admin' => ReportScope::for(admin()), 'manager' => ReportScope::for($manager), 'executive' => ReportScope::for($priya), 'filtered' => ReportScope::for($manager, $project, source('facebook_ad')->id, $priya->id)];
    $checked = 0;

    foreach ($periods as $period) {
        foreach ($scopes as $name => $scope) {
            $total = app(Metrics::class)->total($scope, $period);

            foreach (Measure::cases() as $measure) {
                $this->assertSame(listed($measure, $scope, $period), $total->get($measure), "{$name}, {$measure->value}, {$period->label()}");
                $checked += $total->get($measure);
            }
        }
    }

    // Both months together have something of everything, so this was not comparing zeros.
    $both = app(Metrics::class)->total(ReportScope::company(), $periods[0])->plus(app(Metrics::class)->total(ReportScope::company(), $periods[1]));
    expect($checked)->toBeGreaterThan(500)->and(array_filter(Measure::cases(), fn (Measure $measure) => $both->get($measure) === 0))->toBe([]);
});

test('a week equals its seven days, and the splits add up to the total', function () {
    demoMonth();
    $scope = ReportScope::company();
    $metrics = app(Metrics::class);
    $month = Period::month(CarbonImmutable::parse('2027-02-01'));
    $week = Period::week(CarbonImmutable::parse('2027-02-10'));
    $sum = fn (array $rows) => array_reduce($rows, fn (Numbers $total, Numbers $row) => $total->plus($row), new Numbers);

    $days = array_map(fn (int $offset) => $metrics->total($scope, Period::day($week->from->addDays($offset))), range(0, 6));
    foreach (Measure::cases() as $measure) {
        expect($sum($days)->get($measure))->toBe($metrics->total($scope, $week)->get($measure));

        foreach (['date', 'month', 'user_id', 'source_id', 'project_id'] as $dimension) {
            expect($sum($metrics->by($dimension, $scope, $month))->get($measure))->toBe($metrics->total($scope, $month)->get($measure));
        }
    }
});

test('the funnel, lost reasons, objections, patterns and demand gap open lists of the same size', function () {
    demoMonth();
    $scope = ReportScope::for(User::firstWhere('email', 'manager@example.com'));
    $period = Period::months(CarbonImmutable::parse('2027-01-01'), CarbonImmutable::parse('2027-03-01'));
    [$growth, $report] = [app(GrowthReport::class), app(WinLossReport::class)];

    $funnel = $growth->funnel($scope, $period);
    foreach ($funnel as $step) {
        expect(listed(Measure::ValidLeads, $scope, $period, ['reached' => (string) $step['step']]))->toBe($step['count']);
    }
    expect($funnel[0]['count'])->toBe($growth->total($scope, $period)->get(Measure::ValidLeads))->and($funnel[6]['count'])->toBeGreaterThan(0)->and($funnel[1]['count'])->toBeLessThan($funnel[0]['count']);

    $reasons = $report->reasons($scope, $period);
    expect(array_sum(array_column($reasons, 'count')))->toBe($growth->total($scope, $period)->get(Measure::Lost))->and(count($reasons))->toBeGreaterThan(3);

    foreach (array_keys(WinLossReport::SPLITS) as $split) {
        foreach ($report->reasonsBy(LeadFact::from($split), $scope, $period) as $row) {
            expect(listed(Measure::Lost, $scope, $period, [$split => (string) $row['id']]))->toBe($row['count']);
            foreach ($row['reasons'] as $reason) {
                expect(listed(Measure::Lost, $scope, $period, [$split => (string) $row['id'], 'reason' => (string) $reason['id']]))->toBe($reason['count']);
            }
        }
    }

    $objections = $report->objections($scope, $period);
    expect($objections)->not->toBeEmpty();
    foreach ($objections as $row) {
        expect(listed(Measure::VisitsDone, $scope, $period, ['objection' => (string) $row['id']]))->toBe($row['count']);
    }

    $gaps = $report->demandGap($scope, $period);
    expect($gaps)->not->toBeEmpty();
    foreach ($gaps as $row) {
        expect(listed(Measure::Lost, $scope, $period, ['reason' => (string) $report->noProjectReason(), 'place' => (string) $row['place'], 'bhk' => (string) $row['bhk'], 'band' => (string) $row['band']]))->toBe($row['count']);
    }

    foreach ([LeadFact::Response, LeadFact::FollowUps, LeadFact::Source] as $fact) {
        $rows = $report->patterns($fact, $scope, $period);
        expect(array_sum(array_column($rows, 'closed')))->toBe($growth->total($scope, $period)->get(Measure::Won) + $growth->total($scope, $period)->get(Measure::Lost));
        foreach ($rows as $row) {
            expect(listed(Measure::Won, $scope, $period, [$fact->value => (string) $row['id']]))->toBe($row['won']);
        }
    }

    expect($report->reasonTrend($scope, $period, 3)['reasons'][0]['counts'])->toHaveCount(3)->and($report->daysToBook($scope, $period))->toBeGreaterThan(4);
});

test('past days follow a change made later: a new owner, a late result, a removed record', function () {
    demoMonth();
    $february = Period::month(CarbonImmutable::parse('2027-02-01'));
    [$priya, $arjun] = [User::firstWhere('email', 'priya@example.com'), User::firstWhere('email', 'arjun@example.com')];
    $leads = fn (User $user) => app(Metrics::class)->total(ReportScope::for($user), $february)->get(Measure::Leads);
    [$before, $others] = [$leads($priya), $leads($arjun)];
    $this->travel(10)->minutes();

    $lead = Lead::query()->open()->where('owner_id', $priya->id)->whereBetween('created_at', ['2027-02-01', '2027-02-28'])->firstOrFail();
    app(AssignLead::class)->handle($lead, $arjun, admin());
    $gone = Lead::query()->where('owner_id', $priya->id)->whereNotNull('closed_at')->whereBetween('created_at', ['2027-02-01', '2027-02-28'])->firstOrFail();
    $gone->delete();
    $stamp = DB::table('metric_days')->where('date', '2027-01-05')->value('rebuilt_at');
    app(RebuildDailyMetrics::class)->changedDays();

    expect($leads($priya))->toBe($before - 2)->and($leads($arjun))->toBe($others + 1)->and($leads($priya))->toBe(listed(Measure::Leads, ReportScope::for($priya), $february))
        // Days without a change are left alone.
        ->and(DB::table('metric_days')->where('date', '2027-01-05')->value('rebuilt_at'))->toBe($stamp);
});

test('a lead whose time to be contacted runs out after midnight becomes late without being touched', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-01 19:58'));
    $lead = enquire([], executive());
    $this->travelTo(CarbonImmutable::parse('2027-03-02 00:15'));
    app(RebuildDailyMetrics::class)->handle();
    $late = fn () => app(Metrics::class)->total(ReportScope::company(), Period::day(CarbonImmutable::parse('2027-03-01')))->get(Measure::Late);
    expect($late())->toBe(0)->and($lead->first_response_due_at->toDateTimeString())->toBe('2027-03-02 09:13:00');

    $this->travelTo(CarbonImmutable::parse('2027-03-02 09:20'));
    app(RebuildDailyMetrics::class)->changedDays();
    expect($late())->toBe(1);
});

test('a cancelled booking still counts in its month, and the cancellation separately', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 11:00'));
    $booking = book(Lead::factory()->ownedBy(executive())->create(), ['unit_label' => 'A1', 'booked_on' => '2027-03-10']);
    Booking::whereKey($booking->id)->update(['cancelled_at' => now()]);
    $total = app(Metrics::class)->total(ReportScope::company(), Period::preset('today'));

    expect($total->get(Measure::Bookings))->toBe(1)->and($total->get(Measure::BookingValue))->toBe(4_000_000)->and($total->get(Measure::Cancellations))->toBe(1);
});

test('today is counted live and kept for five minutes', function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 11:00'));
    $today = fn () => app(Metrics::class)->total(ReportScope::company(), Period::preset('today'))->get(Measure::Leads);
    enquire([], executive());
    expect($today())->toBe(1);
    enquire(['mobile' => '98400 99999'], executive());
    expect($today())->toBe(1);
    Cache::flush();
    expect($today())->toBe(2);
});

test('periods compare like with like', function (Period $period, string $previous, string $lastYear) {
    $text = fn (Period $of) => $of->from->toDateString().' '.$of->to->toDateString();
    expect($text($period->previous()))->toBe($previous)->and($text($period->lastYear()))->toBe($lastYear);
})->with(function () {
    $at = fn (string $date) => CarbonImmutable::parse($date);

    return [
        'a full month' => [new Period($at('2027-03-01'), $at('2027-03-31'), 'month'), '2027-02-01 2027-02-28', '2026-03-01 2026-03-31'],
        'February in a leap year' => [new Period($at('2028-02-01'), $at('2028-02-29'), 'month'), '2028-01-01 2028-01-31', '2027-02-01 2027-02-28'],
        'a month that is still running' => [new Period($at('2027-03-01'), $at('2027-03-12'), 'month'), '2027-02-01 2027-02-12', '2026-03-01 2026-03-12'],
        'the 30th of March against February' => [new Period($at('2027-03-01'), $at('2027-03-30'), 'month'), '2027-02-01 2027-02-28', '2026-03-01 2026-03-30'],
        'a running week' => [new Period($at('2027-03-08'), $at('2027-03-10'), 'week'), '2027-03-01 2027-03-03', '2026-03-08 2026-03-10'],
        'thirty days' => [new Period($at('2027-03-01'), $at('2027-03-30')), '2027-01-30 2027-02-28', '2026-03-01 2026-03-30'],
    ];
});

test('response time counts only working hours', function (string $enquired, string $contacted, int $minutes) {
    $lead = Lead::factory()->create(['first_response_due_at' => $enquired, 'first_contacted_at' => $contacted]);
    Lead::query()->toBase()->update(['created_at' => $enquired]);
    expect((int) round((float) Lead::query()->toBase()->selectRaw(app(LeadFacts::class)->responseMinutes().' as minutes')->value('minutes')))->toBe($minutes);
})->with([
    'same day' => ['2027-03-10 10:00', '2027-03-10 10:12', 12],
    'overnight' => ['2027-03-10 19:55', '2027-03-11 09:10', 15],
    'came in at night' => ['2027-03-10 23:00', '2027-03-11 09:05', 5],
    'before opening' => ['2027-03-10 07:00', '2027-03-10 09:20', 20],
    'two days later' => ['2027-03-10 12:00', '2027-03-12 12:00', 1320],
]);
