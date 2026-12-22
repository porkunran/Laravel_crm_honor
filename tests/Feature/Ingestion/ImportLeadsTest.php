<?php

use App\Actions\Activities\AddNote;
use App\Actions\Alerts\SendDueAlerts;
use App\Actions\Imports\CheckImport;
use App\Actions\Imports\ContinueImport;
use App\Actions\Imports\ImportLeadRow;
use App\Actions\Imports\RunImport;
use App\Actions\Imports\StartImport;
use App\Actions\Imports\UndoImport;
use App\Actions\Integrations\CleanUpInbox;
use App\Domain\Imports\RowCheck;
use App\Domain\Imports\WorkbookReader;
use App\Enums\DuplicateChoice;
use App\Enums\ImportKind;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Jobs\ProcessImport;
use App\Livewire\Imports\Index;
use App\Livewire\Imports\Show;
use App\Models\Customer;
use App\Models\Import;
use App\Models\ImportRow;
use App\Models\Lead;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

const HEADINGS = ['Name', 'Mobile', 'Source', 'Email', 'Project', 'BHK', 'Budget from', 'Budget to', 'Location', 'Next follow-up', 'Assigned to', 'Note'];

beforeEach(function () {
    Storage::fake();
    $this->travelTo(CarbonImmutable::parse('2026-12-08 11:00'));
});

/** @param  list<list<mixed>>  $rows */
function checkedImport(array $rows, User $actor, array $headings = HEADINGS): Import
{
    $import = app(StartImport::class)->handle(ImportKind::Leads, workbook(['Sheet1' => [$headings, ...$rows]]), $actor);
    app(CheckImport::class)->handle($import, $import->mapping, $actor);

    return $import->refresh();
}

/** @return array<string, string> the first row's problems by column */
function problemsOf(Import $import): array
{
    return collect($import->rows()->orderBy('id')->first()->problems)->pluck('message', 'field')->all();
}

test('rows become leads with owner, project, requirement and follow-up', function () {
    [$manager, $priya] = managerWithExecutive();
    $project = projectWithUnits('A101');
    $import = checkedImport([
        ['Nisha P', 9840012345, 'Walk-in', 'nisha@example.com', $project->name, '2 BHK', '45 L', '60 L', 'Perungudi', '15/12/2026', $priya->name, 'Wants east facing'],
        ['Karthik', '+91 98400 22222', 'walk in', '', '', '', '', '', '', '', '', ''],
    ], $manager);
    expect($import->status)->toBe(ImportStatus::Preview)->and($import->counts())->toBe(['ready' => 2])->and(Lead::count())->toBe(0);

    app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager);
    $lead = Customer::firstWhere('primary_phone', '+919840012345')->leads()->sole();
    expect($import->fresh()->status)->toBe(ImportStatus::Done)->and(Lead::count())->toBe(2)
        ->and($lead->owner_id)->toBe($priya->id)->and($lead->project_id)->toBe($project->id)->and($lead->requirement->budget_max)->toBe(6_000_000)
        ->and($lead->nextFollowUp->due_at->format('Y-m-d H:i'))->toBe('2026-12-15 10:00')->and($lead->message)->toContain('east facing');
    expect(Lead::whereNull('project_id')->sole())->project_unknown->toBeTrue()->nextFollowUp->not->toBeNull();
});

test('imported leads give one alert per executive, no response clock and no wave of overdue alerts', function () {
    [$manager, $priya] = managerWithExecutive();
    $rows = array_map(fn (int $i) => ["Person {$i}", "984001000{$i}", 'Walk-in', '', '', '', '', '', '', '', $priya->name, ''], range(1, 5));
    app(RunImport::class)->handle(checkedImport($rows, $manager), DuplicateChoice::Add, $manager);
    $this->travel(3)->hours();
    app(SendDueAlerts::class)->handle();

    expect($priya->notifications()->count())->toBe(1)->and($priya->notifications()->first()->data['title'])->toBe('5 imported leads for you')
        ->and(Lead::whereNotNull('first_response_due_at')->count())->toBe(0)->and($manager->notifications()->where('data->title', 'like', 'Import finished%')->count())->toBe(1);
});

test('ticked as new enquiries, each lead gets the timer and alerts of a live lead', function () {
    [$manager, $priya] = managerWithExecutive();
    $import = checkedImport(array_map(fn (int $i) => ["Person {$i}", "984001000{$i}", 'Walk-in', '', '', '', '', '', '', '', $priya->name, ''], range(1, 3)), $manager);
    Livewire::actingAs($manager)->test(Show::class, ['import' => $import])->assertSet('starts_timer', false)->assertSee('These are new enquiries — start the first-call timer')->set('starts_timer', true)->call('run')->assertHasNoErrors();

    expect(Lead::whereNotNull('first_response_due_at')->whereNotNull('first_response_escalates_at')->count())->toBe(3)
        ->and($priya->notifications()->pluck('data')->pluck('title')->filter(fn (string $title) => str_starts_with($title, 'New lead'))->count())->toBe(3)->and($priya->notifications()->count())->toBe(3);

    $this->travel(20)->minutes();
    app(SendDueAlerts::class)->handle();
    expect(Lead::whereNotNull('first_response_alerted_at')->count())->toBe(3)->and($priya->notifications()->where('data->title', 'like', 'Not contacted%')->count())->toBe(3);
    expect(app(UndoImport::class)->handle($import->fresh(), admin()))->toBe(['undone' => 3, 'kept' => 0]);
});

test('each kind of mistake is explained in plain words', function (array $change, string $field, string $message) {
    $manager = manager();
    $row = array_combine(HEADINGS, ['Nisha P', '9840012345', 'Walk-in', '', '', '', '', '', '', '', '', '']);
    $import = checkedImport([array_values($change + $row === $row ? $row : array_replace($row, $change))], $manager);

    expect(problemsOf($import))->toHaveKey($field)->and(problemsOf($import)[$field])->toContain($message);
})->with([
    [['Name' => ''], 'name', "Enter the customer's name"],
    [['Mobile' => '984001234'], 'mobile', 'Has 9 digits'],
    [['Mobile' => ''], 'mobile', 'Enter a 10-digit mobile number'],
    [['Source' => ''], 'source', 'Source is required'],
    [['Source' => 'Pigeon'], 'source', 'Not a source in the CRM'],
    [['Email' => 'nisha@'], 'email', 'Enter an email'],
    [['Project' => 'Nowhere Towers'], 'project', 'Not a project in the CRM'],
    [['BHK' => 'big'], 'bhk', 'Enter the bedrooms'],
    [['Budget from' => '60 L', 'Budget to' => '45 L'], 'budget_max', '"To" is less than "From"'],
    [['Location' => 'Atlantis'], 'location', 'Not found in locations'],
    [['Next follow-up' => '01/12/2026'], 'follow_up', 'has passed'],
    [['Next follow-up' => '31/02/2027'], 'follow_up', 'Not a real date'],
    [['Assigned to' => 'Nobody Here'], 'owner', 'No active person named'],
]);

test('a budget range in one cell, an Excel date and a rounded mobile are understood', function () {
    $import = checkedImport([['Nisha P', 9840012345.0, 'Walk-in', '', '', 3, '45 L - 60 L', '', '', 46371, '', '']], $manager = manager());
    expect(problemsOf($import))->toBe([]);
    app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager);
    $lead = Lead::sole();
    expect($lead->requirement)->budget_min->toBe(4_500_000)->budget_max->toBe(6_000_000)->bhk->toBe(3)->and($lead->nextFollowUp->due_at->format('d/m/Y'))->toBe('15/12/2026');
    expect(RowCheck::date('5-1-27')->format('Y-m-d'))->toBe('2027-01-05')->and(RowCheck::date('25/12/2026 4:30 pm')->format('H:i'))->toBe('16:30')->and(RowCheck::date('12/25/2026'))->toBeNull();
});

test('existing customers are skipped, get an enquiry, or are updated, as chosen', function (DuplicateChoice $choice, int $leads, string $name, string $status) {
    $manager = manager();
    $old = Lead::factory()->ownedBy($manager)->lost()->create();
    $old->customer->update(['name' => 'Old Name', 'primary_phone' => '+919840012345']);
    $import = checkedImport([['New Name', '9840012345', 'Walk-in', 'new@example.com', '', '', '', '', '', '', '', '']], $manager);
    expect($import->rows()->sole()->is_existing)->toBeTrue();
    app(RunImport::class)->handle($import, $choice, $manager);

    expect(Lead::count())->toBe($leads)->and(Customer::sole()->name)->toBe($name)->and($import->rows()->sole()->status->value)->toBe($status);
})->with([[DuplicateChoice::Skip, 1, 'Old Name', 'skipped'], [DuplicateChoice::Add, 2, 'Old Name', 'imported'], [DuplicateChoice::Update, 1, 'New Name', 'updated']]);

test('updating never touches a customer of another team', function () {
    [$manager] = managerWithExecutive();
    [, $other] = managerWithExecutive();
    $lead = Lead::factory()->ownedBy($other)->create();
    $lead->customer->update(['name' => 'Theirs', 'primary_phone' => '+919840012345', 'owner_id' => $other->id]);
    $import = checkedImport([['Mine', '9840012345', 'Walk-in', '', '', '', '', '', '', '', '', '']], $manager);
    app(RunImport::class)->handle($import, DuplicateChoice::Update, $manager);

    expect($lead->customer->fresh()->name)->toBe('Theirs')->and($import->rows()->sole()->status)->toBe(ImportRowStatus::Skipped);
});

test('a do-not-contact customer is an error, whatever is chosen', function () {
    Customer::factory()->create(['primary_phone' => '+919840012345', 'do_not_contact_at' => now()]);
    expect(problemsOf(checkedImport([['Nisha', '9840012345', 'Walk-in', '', '', '', '', '', '', '', '', '']], manager())))->toBe(['mobile' => 'This customer asked not to be contacted']);
});

test('the same mobile twice in a file makes one customer and one lead', function () {
    $row = ['Nisha P', '9840012345', 'Walk-in', '', '', '', '', '', '', '', '', ''];
    $import = checkedImport([$row, $row], $manager = manager());
    expect($import->rows()->pluck('is_existing')->all())->toBe([false, true]);
    app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager);
    expect(Customer::count())->toBe(1)->and(Lead::count())->toBe(1);
});

test('an import that stopped goes on without adding a row twice', function () {
    Queue::fake();
    $manager = manager();
    $import = checkedImport([['One', '9840000001', 'Walk-in', '', '', '', '', '', '', '', '', ''], ['Two', '9840000002', 'Walk-in', '', '', '', '', '', '', '', '', '']], $manager);
    app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager);
    expect(fn () => app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager))->toThrow(ValidationException::class, 'already started');
    app(ImportLeadRow::class)->handle($import->fresh(), $import->rows()->min('id'));
    (new ProcessImport($import->id))->failed(null);
    expect($import->fresh()->status)->toBe(ImportStatus::Failed);

    app(ContinueImport::class)->handle($import);
    foreach ([1, 2] as $worker) {
        app()->call([new ProcessImport($import->id), 'handle']);
    }
    expect(Lead::count())->toBe(2)->and($import->fresh()->status)->toBe(ImportStatus::Done);
});

test('undo removes untouched leads and keeps the ones worked on', function () {
    [$manager, $priya] = managerWithExecutive();
    $import = checkedImport([['One', '9840000001', 'Walk-in', '', '', '', '', '', '', '', $priya->name, ''], ['Two', '9840000002', 'Walk-in', '', '', '', '', '', '', '', $priya->name, '']], $manager);
    app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager);
    $worked = Customer::firstWhere('name', 'Two')->leads()->sole();
    app(AddNote::class)->handle($worked, 'Called him', $priya);

    expect(app(UndoImport::class)->handle($import->fresh(), admin()))->toBe(['undone' => 1, 'kept' => 1]);
    expect(Lead::sole()->id)->toBe($worked->id)->and(Customer::sole()->name)->toBe('Two')->and($import->rows()->where('status', 'kept')->sole()->result)->toContain('has been worked on');
    expect(fn () => app(UndoImport::class)->handle($import->fresh(), admin()))->toThrow(ValidationException::class);
});

test('after undo the same person can enquire again', function () {
    $import = checkedImport([['One', '9840000001', 'Walk-in', '', '', '', '', '', '', '', '', '']], $manager = manager());
    app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager);
    app(UndoImport::class)->handle($import->fresh(), admin());
    expect(enquire(['mobile' => '9840000001'])->isOpen())->toBeTrue();
});

test('after 24 hours an import stays', function () {
    $import = checkedImport([['One', '9840000001', 'Walk-in', '', '', '', '', '', '', '', '', '']], $manager = manager());
    app(RunImport::class)->handle($import, DuplicateChoice::Add, $manager);
    $this->travel(25)->hours();
    expect(fn () => app(UndoImport::class)->handle($import->fresh(), admin()))->toThrow(ValidationException::class, 'within 24 hours');
});

test('own headings are matched by hand once and remembered', function () {
    $file = fn () => workbook(['Data' => [['Who', 'Ring', 'Lead source'], ['Nisha', '9840012345', 'Walk-in']]]);
    $manager = manager();
    $import = app(StartImport::class)->handle(ImportKind::Leads, $file(), $manager);
    expect($import->mapping['leads']['name'])->toBeNull()->and($import->mapping['leads']['source'])->toBe(2);
    expect(fn () => app(CheckImport::class)->handle($import, $import->mapping, $manager))->toThrow(ValidationException::class, 'Choose the column');
    app(CheckImport::class)->handle($import, ['leads' => ['name' => 0, 'mobile' => 1, 'source' => 2]], $manager);

    expect(app(StartImport::class)->handle(ImportKind::Leads, $file(), $manager)->mapping['leads']['mobile'])->toBe(1);
});

test('unreadable, empty and oversized files are refused in plain words', function () {
    $start = fn (UploadedFile $file) => fn () => app(StartImport::class)->handle(ImportKind::Leads, $file, manager());
    expect($start(UploadedFile::fake()->createWithContent('a.xlsx', 'not excel')))->toThrow(ValidationException::class);
    expect($start(workbook(['Sheet1' => [HEADINGS]])))->toThrow(ValidationException::class, 'no rows');
    expect($start(workbook(['Sheet1' => [HEADINGS, ...array_fill(0, WorkbookReader::MOST_ROWS + 1, ['A', '9840012345', 'Walk-in'])]])))->toThrow(ValidationException::class, 'more than 5,000');
});

test('a CSV file works too', function () {
    $import = app(StartImport::class)->handle(ImportKind::Leads, UploadedFile::fake()->createWithContent('leads.csv', "Name,Mobile,Source\nநிஷா,9840012345,Walk-in\n"), $manager = manager());
    app(CheckImport::class)->handle($import, $import->mapping, $manager);
    expect($import->rows()->sole())->data->toMatchArray(['name' => 'நிஷா', 'mobile' => '9840012345'])->status->toBe(ImportRowStatus::Ready);
});

test('the screens take a file from upload to import, with a fix on the way', function () {
    $manager = manager();
    Livewire::actingAs($manager)->test(Index::class)->call('upload')->assertHasErrors('file')
        ->set('file', workbook(['Sheet1' => [HEADINGS, ['Nisha', '9840012345', 'Walk-in', '', '', '', '60 L', '45 L', '', '', '', ''], ['Arun', '98400', 'Walk-in', '', '', '', '', '', '', '', '', '']]]))
        ->call('upload')->assertRedirect(route('imports.show', $import = Import::sole()));

    $page = Livewire::test(Show::class, ['import' => $import])->assertSee('Next: check the rows')->call('check')->assertHasNoErrors()->assertSee('2 rows need')->assertSee('Has 5 digits');
    [$swap, $short] = ImportRow::orderBy('id')->get()->all();
    $page->call('applyFix', $swap->id, 0)->assertSee('1 row needs')
        ->call('edit', $short->id)->set('cells.mobile', '98400')->call('save')->assertSet('rowOpen', true)->set('cells.mobile', '9840022222')->call('save')->assertSet('rowOpen', false)
        ->call('run')->assertHasNoErrors()->assertSee('Import finished')->call('undo')->assertForbidden();
    expect(Lead::count())->toBe(2)->and($swap->fresh()->data)->toMatchArray(['budget_min' => '45 L', 'budget_max' => '60 L']);

    Livewire::actingAs(admin())->test(Show::class, ['import' => $import->fresh()])->call('undo')->assertSee('was undone');
    expect(Lead::count())->toBe(0);
});

test('executives can\'t import, and managers see only their own imports and no projects', function () {
    $import = checkedImport([['One', '9840000001', 'Walk-in', '', '', '', '', '', '', '', '', '']], manager());
    $this->actingAs(executive())->get('/imports')->assertForbidden();
    $this->get(route('imports.show', $import))->assertForbidden();
    $this->get(route('imports.template', 'leads'))->assertForbidden();
    $this->actingAs(manager())->get(route('imports.show', $import))->assertForbidden();
    $this->get(route('imports.errors', $import))->assertForbidden();
    $this->get(route('imports.template', 'projects'))->assertForbidden();
    $this->get('/imports')->assertOk()->assertDontSee('Projects and units');
});

test('the template can be filled in and uploaded, and error rows come back as an Excel file', function () {
    $manager = manager();
    $this->actingAs($manager);
    $template = $this->get(route('imports.template', 'leads'))->assertOk()->getFile()->getPathname();
    $book = IOFactory::load($template);
    expect($book->getSheetNames())->toBe(['Leads', 'Lists', 'Help'])->and($book->getSheet(0)->rangeToArray('A1:L1')[0])->toBe(HEADINGS)->and($book->getSheet(0)->getDataValidation('C2:C2000')->getFormula1())->toContain('Lists!');

    $import = checkedImport([['=1+1', '98400', 'Walk-in', '', '', '', '', '', '', '', '', '']], $manager);
    $errors = IOFactory::load($this->get(route('imports.errors', $import))->assertOk()->getFile()->getPathname())->getSheet(0);
    expect($errors->getCell('M1')->getValue())->toBe('Error')->and($errors->getCell('M2')->getValue())->toContain('Mobile: Has 5 digits')->and($errors->getCell('B2')->getValue())->toBe('98400');
    $this->assertDatabaseHas('activity_log', ['log_name' => 'imports', 'event' => 'exported']);
});

test('files and their rows are forgotten on time', function () {
    $import = checkedImport([['One', '9840000001', 'Walk-in', '', '', '', '', '', '', '', '', '']], manager());
    $path = $import->path;
    $this->travel(31)->days();
    app(CleanUpInbox::class)->handle();
    Storage::assertMissing($path);
    expect($import->fresh()->path)->toBeNull()->and($import->rows()->sole()->data)->toBeNull();
    $this->actingAs($import->user)->get(route('imports.show', $import))->assertOk();
});

test('the counts of a whole sheet add up to its rows, and to the leads and customers made', function () {
    [$manager, $priya] = managerWithExecutive();
    $project = projectWithUnits('A101');
    Lead::factory()->ownedBy($priya)->lost()->create()->customer->update(['primary_phone' => '+919840010001']);
    $row = fn (int $number, array $change = []) => array_values(array_replace(array_combine(HEADINGS, ["Person {$number}", 9_840_010_000 + $number, 'Walk-in', '', $project->name, '2 BHK', '', '45 L', '', '15/12/2026', $priya->name, '']), $change));

    // 150 rows: number 1 is already a customer, every 25th has no source, and the last 10 repeat an earlier mobile.
    $rows = array_map(fn (int $number) => $row($number, $number % 25 === 0 ? ['Source' => ''] : []), range(1, 140));
    $rows = [...$rows, ...array_map(fn (int $number) => $row($number), range(2, 11))];
    [$leads, $customers] = [Lead::count(), Customer::count()];

    $import = checkedImport($rows, $manager);
    expect(array_sum($import->counts()))->toBe(150)->and($import->counts()['error'])->toBe(5);
    app(RunImport::class)->handle($import, DuplicateChoice::Skip, $manager);

    $counts = $import->fresh()->counts();
    expect($import->fresh()->status)->toBe(ImportStatus::Done)->and(array_sum($counts))->toBe(150)
        ->and($counts['error'])->toBe(5)->and($counts['skipped'])->toBe(11)->and($counts['imported'])->toBe(134)
        ->and(Lead::count() - $leads)->toBe(134)->and(Customer::count() - $customers)->toBe(134)
        ->and(Lead::query()->where('owner_id', $priya->id)->open()->whereHas('nextFollowUp')->count())->toBe(134);
});
