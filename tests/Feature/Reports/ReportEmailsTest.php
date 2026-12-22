<?php

use App\Actions\Reports\SendDueReports;
use App\Actions\Settings\UpdateSettings;
use App\Domain\Reports\ReportScope;
use App\Enums\Measure;
use App\Enums\ReportKind;
use App\Mail\ReportMail;
use App\Models\Lead;
use App\Models\User;
use App\Queries\EmailReport;
use App\Queries\Metrics;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** @return list<string> "kind to address", for every report sent by now */
function reportsAt(string $time): array
{
    test()->travelTo(CarbonImmutable::parse($time));
    Mail::fake();
    app(SendDueReports::class)->handle();

    return Mail::sent(ReportMail::class)->map(fn (ReportMail $mail) => "{$mail->kind->value} to {$mail->to[0]['address']}")->sort()->values()->all();
}

test('each report goes out once, at its time, to the right people', function () {
    admin()->update(['email' => 'boss@example.com']);
    manager()->update(['email' => 'lead@example.com']);
    executive()->update(['email' => 'seller@example.com']);
    User::factory()->executive()->create(['is_active' => false]);
    $everyone = ['daily to boss@example.com', 'daily to lead@example.com', 'daily to seller@example.com'];

    // 22/03/2027 is a Monday, 01/04/2027 a Thursday.
    expect(reportsAt('2027-03-21 08:30'))->toBe([])
        ->and(reportsAt('2027-03-22 08:29'))->toBe([])
        ->and(reportsAt('2027-03-22 08:30'))->toBe($everyone)
        ->and(reportsAt('2027-03-22 08:31'))->toBe([])
        ->and(reportsAt('2027-03-22 09:00'))->toBe(['weekly to boss@example.com', 'weekly to lead@example.com'])
        ->and(reportsAt('2027-03-23 09:00'))->toBe($everyone)
        ->and(reportsAt('2027-03-24 12:00'))->toBe([])
        ->and(reportsAt('2027-04-01 09:05'))->toBe([...$everyone, 'monthly to boss@example.com', 'monthly to lead@example.com'])
        ->and(DB::table('report_runs')->where('kind', 'weekly')->value('recipients'))->toBe(2);
});

test('times and recipients come from the settings', function () {
    $admin = admin();
    $admin->update(['email' => 'boss@example.com']);
    manager();
    app(UpdateSettings::class)->handle(['reports.daily_to' => 'nobody', 'reports.weekly_to' => 'admins', 'reports.weekly_time' => '07:15', 'reports.extra_emails' => 'owner@example.com, BOSS@example.com'], $admin);

    expect(reportsAt('2027-03-22 07:15'))->toBe(['weekly to boss@example.com', 'weekly to owner@example.com'])->and(reportsAt('2027-03-22 09:00'))->toBe([]);
});

test('the daily report has yesterday\'s leads and today\'s work, on Monday also Saturday\'s', function () {
    [$manager, $priya] = managerWithExecutive();
    $this->travelTo('2027-03-20 11:00');
    $lead = enquire(['name' => 'Saturday Customer'], $priya)->lead ?? null;
    $lead ??= Lead::latest('id')->firstOrFail();
    $lead->nextFollowUp->update(['due_at' => '2027-03-22 11:00']);
    $this->travelTo('2027-03-22 08:30');

    $mail = new ReportMail(ReportKind::Daily, app(EmailReport::class)->daily($priya, CarbonImmutable::today()) + ['name' => $priya->name]);
    $mail->assertHasSubject('Your day: 1 follow-ups, 0 overdue, 0 visits');
    $mail->assertSeeInHtml('New leads this weekend: 1')->assertSeeInHtml('Saturday Customer')->assertSeeInHtml('11:00 am')->assertSeeInHtml('tab=day', false);

    $other = app(EmailReport::class)->daily(User::factory()->executive()->create(), CarbonImmutable::today());
    expect($other['todayTotal'])->toBe(0)->and($other['sources'])->toBe([])
        ->and(app(EmailReport::class)->daily($manager, CarbonImmutable::today())['todayTotal'])->toBe(1);
});

test('weekly and monthly reports hold the same numbers as the report pages', function () {
    demoMonth();
    $scope = ReportScope::company();
    $month = app(EmailReport::class)->summary(ReportKind::Monthly, $scope, CarbonImmutable::parse('2027-03-01'));
    $week = app(EmailReport::class)->summary(ReportKind::Weekly, $scope, CarbonImmutable::parse('2027-03-15'));
    $total = app(Metrics::class)->total($scope, $month['period']);

    expect($month['period']->label())->toBe('February 2027')->and($month['cards'][0]['value'])->toBe((string) $total->get(Measure::Leads))
        ->and($month['reasons'])->toHaveCount(3)->and($month['yearCards'])->toHaveCount(6)
        ->and($week['period']->label())->toBe('08/03/2027 – 14/03/2027')->and($week['yearCards'])->toBeNull();

    $mail = new ReportMail(ReportKind::Monthly, $month + ['name' => null]);
    $mail->assertHasSubject('Monthly report: February 2027');
    $mail->assertSeeInHtml('Top 3 reasons we lost leads')->assertSeeInHtml($month['reasons'][0]['name'])->assertSeeInHtml('By project')->assertSeeInHtml('tab=month', false);
    (new ReportMail(ReportKind::Weekly, $week + ['name' => null]))->assertSeeInHtml('Week before')->assertDontSeeInHtml('Top 3 reasons');
});
