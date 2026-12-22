<?php

use App\Actions\Imports\CheckImport;
use App\Actions\Imports\RunImport;
use App\Actions\Imports\StartImport;
use App\Actions\Imports\UndoImport;
use App\Actions\Inventory\BlockUnit;
use App\Enums\DuplicateChoice;
use App\Enums\ImportKind;
use App\Enums\ImportStatus;
use App\Livewire\Imports\Show;
use App\Models\Import;
use App\Models\Lead;
use App\Models\Project;
use App\Models\Unit;
use App\Models\UnitConfiguration;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake());

/** @return array<string, list<list<mixed>>> */
function projectBook(array $units = [], array $types = [], string $location = 'Perungudi'): array
{
    return [
        'Projects' => [['Project', 'Location', 'Status', 'Address', 'Possession date', 'RERA number'], ['Skyline OMR', $location, 'Selling', '12 Main Road', '30/06/2028', 'TN/01']],
        'Unit types' => [['Project', 'BHK', 'Property type', 'Saleable from', 'Saleable to', 'Carpet from', 'Carpet to', 'Rate per saleable sq ft'], ...($types ?: [['Skyline OMR', 2, '', 960, 1033, 760, 818, 4500]])],
        'Units' => [['Project', 'Tower', 'Unit no', 'Floor', 'Unit type', 'Saleable sq ft', 'Carpet sq ft', 'Status'], ...($units ?: [['Skyline OMR', 'A', 'A101', 1, '2 BHK', 1000, 800, 'Available'], ['Skyline OMR', 'A', 'A102', 1, '2 BHK', '', '', 'Available']])],
    ];
}

function checkedProjects(array $book, User $admin): Import
{
    $import = app(StartImport::class)->handle(ImportKind::Projects, workbook($book, 'projects.xlsx'), $admin);
    app(CheckImport::class)->handle($import, $import->mapping, $admin);

    return $import->refresh();
}

test('one workbook adds a project, its types and its units', function () {
    $import = checkedProjects(projectBook(), $admin = admin());
    expect($import->rows()->whereNotNull('problems')->pluck('problems')->all())->toBe([]);
    app(RunImport::class)->handle($import, DuplicateChoice::Skip, $admin);

    $project = Project::sole();
    expect($import->fresh()->status)->toBe(ImportStatus::Done)->and($project->name)->toBe('Skyline OMR')->and($project->rera_number)->toBe('TN/01')->and($project->configurations()->sole()->bhk)->toBe(2)
        ->and($project->units()->orderBy('number')->pluck('saleable_sqft', 'number')->all())->toBe(['A101' => 1000, 'A102' => 960]);
});

test('importing it again skips or updates what is there', function () {
    $admin = admin();
    app(RunImport::class)->handle(checkedProjects(projectBook(), $admin), DuplicateChoice::Skip, $admin);
    $again = checkedProjects(projectBook(), $admin);
    expect($again->rows()->where('is_existing', true)->count())->toBe(4);
    app(RunImport::class)->handle($again, DuplicateChoice::Skip, $admin);
    expect($again->counts())->toBe(['skipped' => 4]);

    $changed = checkedProjects(projectBook(types: [['Skyline OMR', 2, '', 960, 1033, 760, 818, 5000]]), $admin);
    app(RunImport::class)->handle($changed, DuplicateChoice::Update, $admin);
    expect($changed->counts())->toBe(['updated' => 4])->and(UnitConfiguration::sole()->rate_per_saleable_sqft)->toEqual(5000)->and(Unit::count())->toBe(2)->and(Project::count())->toBe(1);
});

test('a fixed project row puts the rows that depend on it right', function () {
    $admin = admin();
    $import = checkedProjects(projectBook(location: 'Atlantis'), $admin);
    expect($import->counts())->toBe(['error' => 4]);

    Livewire::actingAs($admin)->test(Show::class, ['import' => $import])->call('edit', $import->rows()->min('id'))->set('cells.location', 'Perungudi')->call('save')->assertSet('rowOpen', false);
    expect($import->counts())->toBe(['ready' => 4]);
});

test('sold units, unknown types and unknown projects are explained', function () {
    $import = checkedProjects(projectBook([['Skyline OMR', 'A', 'A1', 1, '2 BHK', 1000, 800, 'Sold'], ['Skyline OMR', 'A', 'A2', 1, '5 BHK', 1000, 800, 'Available'], ['Other', 'A', 'A3', 1, '2 BHK', 1000, 800, 'Available'], ['Skyline OMR', 'A', 'A4', 1, '2 BHK', 800, 900, 'Available']]), admin());
    $messages = $import->rows()->where('sheet', 'units')->orderBy('id')->get()->map(fn ($row) => $row->problems[0]['message'])->all();
    expect($messages[0])->toContain('bookings')->and($messages[1])->toContain('no unit type')->and($messages[2])->toContain('Not in the CRM')->and($messages[3])->not->toBeEmpty();
});

test('undo removes everything unused, and the same file can come in again', function () {
    $admin = admin();
    $import = checkedProjects(projectBook(), $admin);
    app(RunImport::class)->handle($import, DuplicateChoice::Skip, $admin);
    expect(app(UndoImport::class)->handle($import->fresh(), $admin))->toBe(['undone' => 4, 'kept' => 0])->and(Project::count())->toBe(0);

    app(RunImport::class)->handle($again = checkedProjects(projectBook(), $admin), DuplicateChoice::Skip, $admin);
    expect($again->counts())->toBe(['imported' => 4])->and(Project::sole()->units()->count())->toBe(2);
});

test('undo keeps a unit that is on hold, with its type and project', function () {
    $admin = admin();
    [, $priya] = managerWithExecutive();
    $import = checkedProjects(projectBook(), $admin);
    app(RunImport::class)->handle($import, DuplicateChoice::Skip, $admin);
    app(BlockUnit::class)->handle(Unit::firstWhere('number', 'A101'), Lead::factory()->ownedBy($priya)->create(['project_id' => Project::sole()->id]), $priya);

    expect(app(UndoImport::class)->handle($import->fresh(), $admin))->toBe(['undone' => 1, 'kept' => 3])->and(Unit::sole()->number)->toBe('A101');
});

test('a workbook without our sheets is refused, and a manager can\'t open it', function () {
    expect(fn () => app(StartImport::class)->handle(ImportKind::Projects, workbook(['Data' => [['Project'], ['X']]]), admin()))->toThrow(ValidationException::class, 'needs sheets named');
    $import = checkedProjects(projectBook(), admin());
    $this->actingAs(manager())->get(route('imports.show', $import))->assertForbidden();
    $this->actingAs(admin())->get(route('imports.template', 'projects'))->assertOk();
});
