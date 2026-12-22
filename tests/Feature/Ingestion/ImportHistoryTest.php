<?php

use App\Actions\Activities\AddNote;
use App\Actions\Alerts\SendDueAlerts;
use App\Actions\Customers\EraseCustomer;
use App\Actions\Customers\SaveRequirement;
use App\Actions\Imports\CheckImport;
use App\Actions\Imports\RunImport;
use App\Actions\Imports\StartImport;
use App\Actions\Imports\UndoImport;
use App\Actions\Matches\RunMatching;
use App\Actions\Matches\SendMatchAlerts;
use App\Actions\Reports\RebuildDailyMetrics;
use App\Domain\Imports\OldStatusGuess;
use App\Domain\Imports\RowCheck;
use App\Domain\Intake\NameMatcher;
use App\Domain\Reports\Period;
use App\Domain\Reports\ReportScope;
use App\Enums\ActivityType;
use App\Enums\DuplicateChoice;
use App\Enums\ImportKind;
use App\Enums\ImportStatus;
use App\Enums\LeadFact;
use App\Enums\Measure;
use App\Livewire\Imports\Index;
use App\Livewire\Imports\Show;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Import;
use App\Models\Lead;
use App\Models\ProjectMatch;
use App\Models\User;
use App\Queries\Metrics;
use App\Queries\WinLossReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** As another CRM might export them. */
const OLD_HEADINGS = ['Lead Name', 'Phone No', 'Created On', 'Lead Status', 'Lead Source', 'Lead Owner', 'Last Contacted', 'Next Call', 'Closed On', 'Reason', 'Project Name', 'Budget', 'Locality', 'Remarks'];

beforeEach(function () {
    Storage::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-08 11:00'));
});

/** @return list<string> */
function oldRow(array $change = []): array
{
    return array_values(array_replace(array_combine(OLD_HEADINGS, ['Nisha P', '9840012345', '05/03/2026', 'Hot', 'Walk-in', '', '', '', '', '', '', '', '', '']), $change));
}

/** @return array<string, array<string, mixed>> what a person would choose for the statuses used here */
function oldNames(array $more = []): array
{
    $status = fn (string $stage, ?string $call = null, ?string $reason = null) => ['stage' => option("stage.{$stage}")->id, 'call_status' => $call ? option("call_status.{$call}")->id : null, 'reason' => $reason ? option($reason)->id : null];

    return array_replace_recursive(['status' => [
        'hot' => $status('qualified'), 'fresh' => $status('new'), 'rnr2' => $status('new', 'rnr'), 'later' => $status('contacted', 'future_prospect'), 'dead' => $status('lost', null, 'lost_reason.not_interested'),
        'booked' => $status('won'), 'junk' => $status('disqualified', null, 'disqualify_reason.spam'), 'dnd' => $status('lost', null, 'lost_reason.opted_out'),
    ]], $more);
}

function checkedHistory(array $rows, User $actor, array $names = []): Import
{
    $import = app(StartImport::class)->handle(ImportKind::History, workbook(['Export' => [OLD_HEADINGS, ...$rows]]), $actor);
    app(CheckImport::class)->handle($import, $import->mapping, $actor, oldNames($names));

    return $import->refresh();
}

function importedHistory(array $rows, User $actor, array $names = []): Import
{
    $import = checkedHistory($rows, $actor, $names);
    app(RunImport::class)->handle($import, DuplicateChoice::Skip, $actor, reviewOn: CarbonImmutable::parse('2026-12-15'));

    return $import->refresh();
}

function historyProblems(Import $import): array
{
    return collect($import->rows()->sole()->problems)->pluck('message', 'field')->all();
}

test('an old lead keeps its dates, stage, owner, reason and notes', function () {
    [$manager, $priya] = managerWithExecutive();
    $project = projectWithUnits('A101');
    $import = importedHistory([oldRow(['Lead Status' => 'Dead', 'Lead Owner' => $priya->name, 'Last Contacted' => '20/04/2026 16:30', 'Closed On' => '02/05/2026', 'Reason' => 'Price too high', 'Project Name' => $project->name, 'Budget' => '45 L - 60 L', 'Remarks' => "Wants east facing.\nCalled twice."])],
        $manager, ['lost_reason' => ['pricetoohigh' => option('lost_reason.budget_mismatch')->id]]);

    expect($import->status)->toBe(ImportStatus::Done)->and($import->counts())->toBe(['imported' => 1]);
    $lead = Lead::sole();
    $date = fn (?CarbonImmutable $at) => $at?->format('Y-m-d H:i');
    expect($lead)->is_history->toBeTrue()->owner_id->toBe($priya->id)->stage_id->toBe(option('stage.lost')->id)->lost_reason_id->toBe(option('lost_reason.budget_mismatch')->id)->project_id->toBe($project->id)
        ->and($date($lead->created_at))->toBe('2026-03-05 10:00')->and($date($lead->closed_at))->toBe('2026-05-02 10:00')->and($date($lead->stage_changed_at))->toBe('2026-05-02 10:00')
        ->and($date($lead->last_activity_at))->toBe('2026-05-02 10:00')->and($lead->requirement->budget_max)->toBe(6_000_000)->and($lead->requirement->is_active)->toBeTrue()
        ->and($date($lead->customer->created_at))->toBe('2026-03-05 10:00')->and($date($lead->customer->consents()->sole()->given_at))->toBe('2026-03-05 10:00')
        ->and($lead->statusHistory()->orderBy('id')->get()->map(fn ($change) => $date($change->created_at))->all())->toBe(['2026-03-05 10:00', '2026-05-02 10:00'])
        ->and($date($lead->assignments()->sole()->created_at))->toBe('2026-03-05 10:00');

    $note = $lead->activities()->where('type', ActivityType::Note)->sole();
    expect($note->body)->toBe("Wants east facing.\nCalled twice.")->and($date($note->occurred_at))->toBe('2026-04-20 16:30')
        ->and($date($lead->activities()->where('type', ActivityType::Enquiry)->sole()->occurred_at))->toBe('2026-03-05 10:00')
        ->and($date($lead->activities()->where('type', ActivityType::FollowUp)->sole()->occurred_at))->toBe('2026-04-20 16:30')
        ->and($lead->activities()->where('type', ActivityType::Details)->sole()->body)->toContain('Status: Dead')->toContain('Lost reason: Price too high')->toContain("Owner: {$priya->name}");
    $this->actingAs($manager)->get(route('leads.show', $lead))->assertOk()->assertSee('Old CRM');
});

test('no timer starts, nobody is alerted and nothing is called a first call', function () {
    [$manager, $priya] = managerWithExecutive();
    $importer = admin();
    $rows = array_map(fn (int $i) => oldRow(['Phone No' => "984001000{$i}", 'Lead Status' => $i % 2 ? 'Fresh' : 'Hot', 'Lead Owner' => $priya->name]), range(1, 6));
    importedHistory($rows, $importer);
    expect(Lead::count())->toBe(6)->and(Lead::where(fn ($query) => $query->whereNotNull('first_response_due_at')->orWhereNotNull('first_response_escalates_at'))->count())->toBe(0)
        ->and(FollowUp::where('title', 'First call')->count())->toBe(0);

    foreach ([1, 24 * 8, 24 * 12] as $hours) {
        $this->travel($hours)->hours();
        app(SendDueAlerts::class)->handle();
        app(SendMatchAlerts::class)->handle();
    }
    expect($priya->notifications()->count())->toBe(0)->and($manager->notifications()->count())->toBe(0)
        // Only the person who started it hears that it has finished.
        ->and($importer->notifications()->pluck('data')->pluck('title')->all())->toBe(['Import finished: leads.xlsx']);
});

test('every open old lead has one next action: the planned date, or a review on the chosen day', function () {
    [$manager, $priya] = managerWithExecutive();
    importedHistory([
        oldRow(['Lead Name' => 'Planned', 'Phone No' => '9840000001', 'Next Call' => '20/12/2026', 'Lead Owner' => $priya->name]),
        oldRow(['Lead Name' => 'Missed', 'Phone No' => '9840000002', 'Next Call' => '20/03/2026']),
        oldRow(['Lead Name' => 'Prospect', 'Phone No' => '9840000003', 'Lead Status' => 'Later']),
        oldRow(['Lead Name' => 'Closed', 'Phone No' => '9840000004', 'Lead Status' => 'Dead', 'Next Call' => '20/12/2026']),
    ], $manager);
    $next = fn (string $name) => Lead::whereRelation('customer', 'name', $name)->sole()->nextFollowUp;

    expect($next('Planned'))->title->toBe('Follow-up call')->assigned_to->toBe($priya->id)->overdue_alerted_at->toBeNull()->and($next('Planned')->due_at->format('Y-m-d H:i'))->toBe('2026-12-20 10:00')
        ->and($next('Missed'))->title->toBe('Review old lead')->and($next('Missed')->due_at->format('Y-m-d H:i'))->toBe('2026-12-15 10:00')
        ->and($next('Prospect')->due_at->format('Y-m-d'))->toBe('2026-12-15')->and($next('Closed'))->toBeNull()
        ->and(Lead::open()->whereDoesntHave('nextFollowUp')->count())->toBe(0);
});

test('stages and call statuses come from what was chosen for each old status', function () {
    $manager = manager();
    importedHistory([
        oldRow(['Phone No' => '9840000001', 'Lead Status' => 'RNR-2']), oldRow(['Phone No' => '9840000002', 'Lead Status' => 'Junk']), oldRow(['Phone No' => '9840000003', 'Lead Status' => 'Booked', 'Closed On' => '01/06/2026']),
    ], $manager);
    [$rnr, $junk, $won] = array_map(fn (int $i) => Customer::firstWhere('primary_phone', "+91984000000{$i}")->leads()->sole(), [1, 2, 3]);

    expect($rnr->callStatusLabel())->toBe('RNR 2')->and($rnr->isOpen())->toBeTrue()
        ->and($junk->closeReason())->toBe('Spam')->and($junk->closed_at->format('Y-m-d'))->toBe('2026-03-05')
        ->and($won->stage_id)->toBe(option('stage.won')->id)->and($won->booking)->toBeNull()->and($won->requirement->is_active)->toBeFalse();

    // A past buyer who looks again is matched again.
    app(SaveRequirement::class)->handle($won->customer, $won->requirement, ['bhk' => 3], $manager);
    expect($won->requirement->fresh()->is_active)->toBeTrue();
});

test('reports count old leads on their original dates, also in months already counted', function () {
    [$manager, $priya] = managerWithExecutive();
    Lead::factory()->ownedBy($priya)->create(['created_at' => '2026-01-10 11:00', 'first_contacted_at' => '2026-01-10 11:10']);
    app(RebuildDailyMetrics::class)->handle();
    $this->travel(5)->minutes();

    importedHistory([
        oldRow(['Phone No' => '9840000001', 'Lead Owner' => $priya->name]),
        oldRow(['Phone No' => '9840000002', 'Lead Owner' => $priya->name, 'Lead Status' => 'Dead', 'Closed On' => '02/05/2026']),
        oldRow(['Phone No' => '9840000003', 'Lead Owner' => $priya->name, 'Lead Status' => 'Booked', 'Closed On' => '03/05/2026']),
        oldRow(['Phone No' => '9840000004', 'Lead Owner' => $priya->name, 'Created On' => '10/11/2025']),
    ], $manager);
    app(RebuildDailyMetrics::class)->changedDays();

    $scope = ReportScope::for($manager);
    $month = fn (string $day) => app(Metrics::class)->total($scope, Period::month(CarbonImmutable::parse($day)));
    expect($month('2026-03-01')->get(Measure::Leads))->toBe(3)->and($month('2025-11-01')->get(Measure::Leads))->toBe(1)->and($month('2026-12-01')->get(Measure::Leads))->toBe(0)
        ->and($month('2026-05-01')->get(Measure::Lost))->toBe(1)->and($month('2026-05-01')->get(Measure::Won))->toBe(1)->and($month('2026-05-01')->get(Measure::Bookings))->toBe(0)
        ->and($month('2026-03-01')->get(Measure::Late))->toBe(0)->and($month('2026-03-01')->get(Measure::InTime))->toBe(0)->and($month('2026-12-01')->get(Measure::Contacted))->toBe(0);

    // The nightly count agrees.
    app(RebuildDailyMetrics::class)->handle();
    expect($month('2026-03-01')->get(Measure::Leads))->toBe(3)->and($month('2025-11-01')->get(Measure::Leads))->toBe(1);

    // How fast they were called is not known, so it isn't guessed.
    foreach ([LeadFact::Response, LeadFact::FollowUps] as $fact) {
        expect(array_column(app(WinLossReport::class)->patterns($fact, $scope, Period::month(CarbonImmutable::parse('2026-05-01'))), 'name'))->toBe(['Not known (old CRM)']);
    }
});

test('people who left keep their closed leads; their open ones wait for an owner', function () {
    [$manager, $priya] = managerWithExecutive();
    $priya->update(['is_active' => false]);
    importedHistory([
        oldRow(['Phone No' => '9840000001', 'Lead Owner' => $priya->name]), oldRow(['Phone No' => '9840000002', 'Lead Owner' => $priya->name, 'Lead Status' => 'Dead']),
        oldRow(['Phone No' => '9840000003', 'Lead Owner' => 'Somebody Else']),
    ], $manager, ['owner' => ['somebodyelse' => 0]]);
    $leads = Lead::orderBy('customer_id')->with('customer')->get()->keyBy(fn (Lead $lead) => substr($lead->customer->primary_phone, -1));

    expect($leads[1]->owner_id)->toBeNull()->and($leads[2]->owner_id)->toBe($priya->id)->and($leads[3]->owner_id)->toBeNull()
        ->and($leads[3]->activities()->where('type', ActivityType::Details)->sole()->body)->toContain('Owner: Somebody Else');
    Livewire::actingAs($manager)->test(App\Livewire\Leads\Index::class)->assertSee($leads[1]->customer->name);
});

test('one customer with several old leads keeps them all, linked in order', function () {
    $manager = manager();
    [$one, $two] = [projectWithUnits('A1'), projectWithUnits('B1')];
    importedHistory([
        oldRow(['Created On' => '01/02/2025', 'Lead Status' => 'Dead', 'Project Name' => $one->name]),
        oldRow(['Created On' => '01/09/2025', 'Project Name' => $one->name, 'Remarks' => 'The older one']),
        oldRow(['Created On' => '01/03/2026', 'Lead Status' => 'Later', 'Project Name' => $one->name]),
        oldRow(['Created On' => '01/04/2026', 'Project Name' => $two->name]),
    ], $manager);
    $leads = Customer::sole()->leads()->with('callStatus')->orderBy('created_at')->get();

    // Two open ones for the first project: the newest is the lead, the older enquiry is on its timeline.
    expect($leads->map(fn (Lead $lead) => $lead->created_at->format('Y-m-d'))->all())->toBe(['2025-02-01', '2026-03-01', '2026-04-01'])
        ->and($leads->map(fn (Lead $lead) => $lead->previous_lead_id)->all())->toBe([null, $leads[0]->id, $leads[1]->id])
        ->and($leads[1]->callStatus->system_key)->toBe('call_status.future_prospect')->and($leads[1]->activities()->where('body', 'The older one')->sole()->occurred_at->format('Y-m-d'))->toBe('2025-09-01')
        ->and(Customer::sole()->created_at->format('Y-m-d'))->toBe('2025-02-01');
    expect(app(UndoImport::class)->handle(Import::sole(), admin()))->toBe(['undone' => 3, 'kept' => 0])->and(Customer::count())->toBe(0);
});

test('a lead already open in the CRM stays as it is and gets the old enquiry on its timeline', function () {
    [$manager, $priya] = managerWithExecutive();
    $lead = enquire(['mobile' => '9840012345'], $priya);
    $before = $lead->fresh()->only(['stage_id', 'owner_id', 'created_at', 'last_activity_at']);
    $import = importedHistory([oldRow(['Remarks' => 'From long ago'])], $manager);

    expect(Lead::count())->toBe(1)->and($lead->fresh()->only(array_keys($before)))->toEqual($before)->and($lead->fresh()->nextFollowUp->is($lead->nextFollowUp()->first()))->toBeTrue()
        ->and($lead->activities()->where('body', 'From long ago')->exists())->toBeTrue()->and($import->rows()->sole()->result)->toContain("Added to open lead {$lead->code}");
});

test('the same file twice adds nothing', function () {
    $manager = manager();
    $rows = [oldRow(['Phone No' => '9840000001']), oldRow(['Phone No' => '9840000002', 'Lead Status' => 'Dead']), oldRow(['Phone No' => '9840000002', 'Lead Status' => 'Dead'])];
    expect(importedHistory($rows, $manager)->counts())->toEqualCanonicalizing(['imported' => 2, 'skipped' => 1]);
    $counts = [Lead::count(), Customer::count(), DB::table('activities')->count()];

    $again = checkedHistory($rows, $manager);
    expect($again->rows()->where('is_existing', true)->count())->toBe(3);
    app(RunImport::class)->handle($again, DuplicateChoice::Skip, $manager, reviewOn: CarbonImmutable::parse('2026-12-15'));
    expect($again->fresh()->counts())->toBe(['skipped' => 3])->and([Lead::count(), Customer::count(), DB::table('activities')->count()])->toBe($counts);
});

test('someone who opted out is not contacted again, unless they enquired since', function () {
    $manager = manager();
    importedHistory([oldRow(['Phone No' => '9840000001', 'Lead Status' => 'DND', 'Closed On' => '01/05/2026']), oldRow(['Phone No' => '9840000002', 'Lead Status' => 'DND', 'Closed On' => '01/05/2026']), oldRow(['Phone No' => '9840000002', 'Created On' => '01/08/2026'])], $manager);
    [$out, $back] = [Customer::firstWhere('primary_phone', '+919840000001'), Customer::firstWhere('primary_phone', '+919840000002')];

    expect($out->do_not_contact_at->format('Y-m-d'))->toBe('2026-05-01')->and($out->consents()->whereNull('withdrawn_at')->count())->toBe(0)->and($back->do_not_contact_at)->toBeNull();
    expect(historyProblems(checkedHistory([oldRow(['Phone No' => '9840000001', 'Created On' => '01/09/2026'])], $manager)))->toHaveKey('status')
        ->and(historyProblems(checkedHistory([oldRow(['Phone No' => '9840000001', 'Created On' => '01/01/2025', 'Lead Status' => 'Dead'])], $manager)))->toBe([]);

    app(UndoImport::class)->handle(Import::orderBy('id')->first(), admin());
    expect(Customer::withTrashed()->find($out->id)->do_not_contact_at)->toBeNull();
});

test('what fits an old lead today is listed without an alert; a later project is alerted', function () {
    [$manager, $priya] = managerWithExecutive();
    $project = projectWithUnits('A101');
    $wants = ['Lead Status' => 'Dead', 'Lead Owner' => $priya->name, 'Budget' => '1 Cr', 'Locality' => $project->locality->name];
    importedHistory([oldRow($wants)], $manager);
    $need = Lead::sole()->requirement;
    $need->update(['bhk' => $project->configurations()->sole()->bhk]);
    app(RunMatching::class)->forRequirement($need->id, quiet: true);
    expect(ProjectMatch::where('requirement_id', $need->id)->sole()->notified_at)->not->toBeNull();
    $this->travel(5)->minutes();
    app(SendMatchAlerts::class)->handle();
    expect($priya->notifications()->count())->toBe(0);

    $later = projectWithUnits('B101');
    $later->update(['locality_id' => $project->locality_id]);
    app(RunMatching::class)->forConfiguration($later->configurations()->sole()->id);
    $this->travel(5)->minutes();
    app(SendMatchAlerts::class)->handle();
    expect($priya->notifications()->count())->toBe(1);
});

test('mistakes in a row are explained in plain words', function (array $change, string $field, string $message) {
    expect(historyProblems(checkedHistory([oldRow($change)], manager())))->toHaveKey($field)->{$field}->toContain($message);
})->with([
    [['Created On' => ''], 'enquired_on', 'Enter the date of the enquiry'],
    [['Created On' => '03/25/2026'], 'enquired_on', 'Not a real date'],
    [['Created On' => '25/12/2026'], 'enquired_on', 'still to come'],
    [['Last Contacted' => '01/01/2026'], 'last_follow_up', 'before the enquiry date'],
    [['Lead Status' => 'Lost', 'Closed On' => '01/01/2026'], 'closed_on', 'before the enquiry date'],
    [['Lead Status' => 'Mystery'], 'status', 'Nobody has chosen yet what "Mystery" is'],
    [['Lead Status' => 'Dead', 'Reason' => 'Moon phase'], 'lost_reason', 'Moon phase'],
    [['Lead Source' => 'Pigeon'], 'source', 'Pigeon'],
    [['Lead Source' => ''], 'source', 'Empty'],
    [['Lead Owner' => 'Nobody Here'], 'owner', 'Nobody Here'],
    [['Project Name' => 'Nowhere Towers'], 'project', 'Nowhere Towers'],
    [['Phone No' => '98400'], 'mobile', 'Has 5 digits'],
]);

test('dates are read as other programs write them', function (string $text, ?string $date) {
    expect(RowCheck::date($text)?->format('Y-m-d H:i'))->toBe($date);
})->with([['2024-03-05', '2024-03-05 00:00'], ['2024-03-05 16:20:10', '2024-03-05 16:20'], ['2024-03-05T16:20:10', '2024-03-05 16:20'], ['5 Mar 2024', '2024-03-05 00:00'], ['05-Mar-24 4:20 pm', '2024-03-05 16:20'], ['5 March 2024', '2024-03-05 00:00'],
    ['31 Feb 2024', null], ['5 Foo 2024', null], ['05/03/2024', '2024-03-05 00:00'], ['2024-13-05', null]]);

test('usual status names are guessed', function (string $name, ?string $stage, ?string $callStatus = null) {
    expect(OldStatusGuess::for($name)['stage'] ?? null)->toBe($stage ? "stage.{$stage}" : null)->and(OldStatusGuess::for($name)['call_status'] ?? null)->toBe($callStatus ? "call_status.{$callStatus}" : null);
})->with([['Not Interested', 'lost'], ['Interested', 'qualified'], ['Site Visit Done', 'visit_done'], ['SITE_VISIT_PLANNED', 'visit_scheduled'], ['Booked', 'won'], ['Junk Lead', 'disqualified'], ['RNR 3', 'new', 'rnr'], ['Call later', 'contacted', 'callback'], ['Future prospect', 'contacted', 'future_prospect'], ['Fresh Lead', 'new'], ['Zzz', null]]);

test('the screens match columns, then names, and remember both', function () {
    [$manager, $priya] = managerWithExecutive();
    $file = fn () => workbook(['Export' => [OLD_HEADINGS, oldRow(['Lead Owner' => 'Ex Person']), oldRow(['Phone No' => '9840000002', 'Lead Status' => 'Closed', 'Lead Owner' => $priya->name, 'Lead Source' => 'Pigeon'])]]);
    Livewire::actingAs($manager)->test(Index::class)->set('kind', 'history')->assertSee('Your export from the old CRM works as it is')->set('file', $file())->call('upload')->assertRedirect();
    $import = Import::sole();

    $page = Livewire::test(Show::class, ['import' => $import])->assertSee('Next: match old names')->call('check')->assertHasNoErrors()->assertSee('Say what each name of your old CRM is here')->assertSee('Ex Person')->assertDontSee("{$priya->name} (1 row)");
    expect($import->fresh()->rows()->count())->toBe(0)->and($page->get('choices.status.0.stage'))->toBe(option('stage.qualified')->id)->and($page->get('choices.status.1.stage'))->toBe('');
    $page->call('match')->assertHasErrors(['choices.status.1.stage', 'choices.owner.0.to', 'choices.source.0.to']);

    $page->set('choices.status.1.stage', option('stage.lost')->id)->set('choices.owner.0.to', 0)->set('choices.source.0.to', source()->id)->call('match')->assertHasErrors('choices.status.1.reason')
        ->set('choices.status.1.reason', option('disqualify_reason.spam')->id)->call('match')->assertHasErrors('choices.status.1.reason')
        ->set('choices.status.1.reason', option('lost_reason.location')->id)->call('match')->assertHasNoErrors()->assertSee('Review old open leads by')->assertDontSee('start the first-call timer')
        ->set('review_on', '2026-12-01')->call('run')->assertHasErrors('review_on')->set('review_on', '2026-12-20')->call('run')->assertHasNoErrors()->assertSee('Import finished');
    expect(Lead::count())->toBe(2)->and(Lead::open()->sole()->nextFollowUp->due_at->format('Y-m-d'))->toBe('2026-12-20')->and(Lead::whereNotNull('closed_at')->sole()->closeReason())->toBe('Location');

    // The next file starts with the same answers.
    $next = app(StartImport::class)->handle(ImportKind::History, $file(), $manager);
    Livewire::test(Show::class, ['import' => $next])->call('check')->assertSet('choices.status.1.stage', option('stage.lost')->id)->assertSet('choices.owner.0.to', 0)->assertSet('choices.source.0.to', source()->id)
        ->call('backToColumns')->assertSee('Next: match old names');
});

test('history starts only with a review day, and only for people who may import', function () {
    $manager = manager();
    $import = checkedHistory([oldRow()], $manager);
    expect(fn () => app(RunImport::class)->handle($import, DuplicateChoice::Skip, $manager))->toThrow(ValidationException::class, 'Choose a day');

    Livewire::actingAs(manager())->test(Show::class, ['import' => $import])->assertForbidden();
    $this->actingAs(executive())->get('/imports?kind=history')->assertForbidden();
    $this->get(route('imports.template', 'history'))->assertForbidden();
    $this->actingAs($manager);
    $page = Livewire::test(Show::class, ['import' => $import]);
    $this->actingAs(executive());
    $page->call('match')->assertForbidden();
    expect(Lead::count())->toBe(0);
});

test('undo removes old leads, closed ones too, and keeps the ones worked on', function () {
    [$manager, $priya] = managerWithExecutive();
    $import = importedHistory([oldRow(['Phone No' => '9840000001', 'Lead Status' => 'Dead']), oldRow(['Phone No' => '9840000002', 'Lead Owner' => $priya->name])], $manager);
    $worked = Lead::open()->sole();
    app(AddNote::class)->handle($worked, 'Called him', $priya);
    expect(app(UndoImport::class)->handle($import, admin()))->toBe(['undone' => 1, 'kept' => 1])->and(Lead::sole()->id)->toBe($worked->id);
});

test('the template reads back, error rows can be downloaded, and erasing covers what came in', function () {
    $admin = admin();
    $this->actingAs($admin);
    $book = IOFactory::load($this->get(route('imports.template', 'history'))->assertOk()->getFile()->getPathname());
    expect($book->getSheet(0)->rangeToArray('A1:E1')[0])->toBe(['Name', 'Mobile', 'Enquiry date', 'Status', 'Source'])->and($book->getSheetNames())->toBe(['Leads', 'Lists', 'Help']);

    $import = importedHistory([oldRow(['Lead Name' => 'Zubaida Unique', 'Remarks' => 'Zubaida said hello']), oldRow(['Phone No' => '98400'])], $admin);
    $errors = IOFactory::load($this->get(route('imports.errors', $import))->assertOk()->getFile()->getPathname())->getSheet(0);
    expect($errors->getCell('R1')->getValue())->toBe('Error')->and($errors->getCell('R2')->getValue())->toContain('Mobile: Has 5 digits');

    app(EraseCustomer::class)->handle(Lead::sole()->customer, $admin);
    foreach (['activities', 'import_rows', 'customers', 'leads', 'follow_ups', 'imports', 'import_mappings', 'consents'] as $table) {
        expect(DB::table($table)->get()->toJson())->not->toContain('Zubaida')->not->toContain('9840012345');
    }
});

test('the counts of a mixed export add up to its rows', function () {
    [$manager, $priya] = managerWithExecutive();
    $statuses = ['Hot', 'Fresh', 'Dead', 'Booked', 'Junk'];
    $rows = array_map(fn (int $i) => oldRow(['Phone No' => (string) (9_840_010_000 + $i), 'Lead Status' => $statuses[$i % 5], 'Lead Owner' => $priya->name, 'Created On' => CarbonImmutable::parse('2025-01-01')->addDays($i)->format('Y-m-d')] + ($i % 20 === 0 ? ['Lead Source' => ''] : [])), range(1, 100));
    $counts = importedHistory($rows, $manager)->counts();

    expect(array_sum($counts))->toBe(100)->and($counts)->toEqualCanonicalizing(['imported' => 95, 'error' => 5])->and(Lead::count())->toBe(95)->and(Lead::open()->count())->toBe(35)
        ->and(Lead::where('created_at', '>=', '2026-01-01')->count())->toBe(0)->and(NameMatcher::key('RNR-2'))->toBe('rnr2');
});
