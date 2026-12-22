<?php

namespace App\Livewire\Imports;

use App\Actions\Imports\CheckImport;
use App\Actions\Imports\ContinueImport;
use App\Actions\Imports\RunImport;
use App\Actions\Imports\UndoImport;
use App\Domain\Imports\ImportColumns;
use App\Domain\Imports\OldNames;
use App\Domain\Imports\WorkbookReader;
use App\Domain\Intake\NameMatcher;
use App\Domain\Support\MasterData;
use App\Enums\DuplicateChoice;
use App\Enums\ImportKind;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Enums\SystemStage;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Import;
use App\Models\ImportRow;
use App\Rules\OldNameRules;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Steps 2 to 4 of an import: match columns, check and fix the rows, import, and undo. */
#[Title('Import')]
class Show extends Component
{
    use WithActor, WithFormFeedback, WithPagination;

    #[Locked]
    public int $importId;

    /** Back at the columns after the rows were checked. */
    #[Locked]
    public bool $rematching = false;

    /** @var array<string, array<string, int|string|null>> column number for each field, by sheet */
    public array $mapping = [];

    /** @var array<string, array{headings: list<string>, example: list<string>}> */
    #[Locked]
    public array $columns = [];

    /** @var array<string, list<array{name: string, rows: int}>> the names of the old CRM still to be matched; empty when not at that step */
    #[Locked]
    public array $toDecide = [];

    /** @var array<string, array<int, array<string, int|string|null>>> what each of them is here */
    public array $choices = [];

    /** When old open leads without a next date are due. */
    public string $review_on = '';

    public string $duplicates = '';

    public bool $starts_timer = false;

    #[Url(except: '')]
    public string $show = '';

    #[Locked]
    public ?int $rowId = null;

    public bool $rowOpen = false;

    /** @var array<string, string> the cells of the row being fixed */
    public array $cells = [];

    public function mount(Import $import, WorkbookReader $reader): void
    {
        $this->authorize('view', $import);
        $this->importId = $import->id;
        $this->duplicates = $import->duplicates->value;
        $this->review_on = CarbonImmutable::today()->addWeek()->toDateString();

        if ($import->status === ImportStatus::Mapping) {
            $this->readColumns($import, $reader);
        }
    }

    public function updatedShow(): void
    {
        $this->resetPage();
    }

    public function choose(string $show): void
    {
        $this->show = $show;
        $this->resetPage();
    }

    public function rematch(WorkbookReader $reader): void
    {
        $import = $this->import('update');
        abort_unless($import->status === ImportStatus::Preview, 409);

        if ($import->path === null) {
            $this->notify('The file was deleted, because a customer in it asked to be erased. Upload a new file to change the columns.', 'warning');

            return;
        }

        $this->readColumns($import, $reader);
        $this->rematching = true;
    }

    public function check(CheckImport $action): void
    {
        $import = $this->import('update');

        $this->submit(function () use ($action, $import) {
            $this->validate(['mapping' => ['array'], 'mapping.*' => ['array'], 'mapping.*.*' => ['nullable', 'integer', 'min:0']]);

            if ($import->kind !== ImportKind::History) {
                $action->handle($import, $this->chosenColumns(), $this->actor());

                return;
            }

            $names = $action->names($import, $this->chosenColumns());
            $this->toDecide = array_map(fn (array $entries) => array_map(fn (array $entry) => ['name' => $entry['name'], 'rows' => $entry['rows']], $entries), $names);
            $this->choices = array_map(fn (array $entries) => array_column($entries, 'choice'), $names);
        });

        if ($this->toDecide === []) {
            $this->checked();
        }
    }

    public function backToColumns(): void
    {
        $this->reset('toDecide', 'choices');
        $this->clearFormFeedback();
    }

    /** Another stage needs another reason. Without a key, several choices were sent at once; the rules check those. */
    public function updatedChoices(mixed $value, ?string $key = null): void
    {
        if (preg_match('/^status\.(\d+)\.stage$/', (string) $key, $parts) === 1) {
            $this->choices['status'][(int) $parts[1]]['reason'] = '';
        }
    }

    /** Old leads only: every name of the old CRM has a place here, so the rows can be checked. */
    public function match(CheckImport $action, MasterData $masterData): void
    {
        $import = $this->import('update');
        abort_if($this->toDecide === [], 409);

        $this->submit(function () use ($action, $import, $masterData) {
            $this->validate(OldNameRules::rules($this->toDecide, $this->choices, new OldNames($import->user, $masterData), $masterData), OldNameRules::messages());
            $chosen = $action->remembered($import);

            foreach ($this->toDecide as $list => $entries) {
                foreach ($entries as $index => $entry) {
                    $choice = array_map(fn (mixed $id) => $id === '' || $id === null ? null : (int) $id, $this->choices[$list][$index]);
                    $chosen[$list][NameMatcher::key($entry['name'])] = $list === 'status' ? $choice : $choice['to'];
                }
            }

            $action->handle($import, $this->chosenColumns(), $this->actor(), $chosen);
        });

        $this->checked();
    }

    private function checked(): void
    {
        $this->reset('rematching', 'columns', 'show', 'toDecide', 'choices');
        $this->resetPage();
    }

    /** @return array<string, array<string, int|null>> */
    private function chosenColumns(): array
    {
        return array_map(fn (array $fields) => array_map(fn (mixed $column) => $column === '' || $column === null ? null : (int) $column, $fields), $this->mapping);
    }

    public function edit(int $rowId): void
    {
        $row = $this->row($rowId);
        $this->rowId = $row->id;
        $this->cells = array_map(strval(...), $row->data ?? []);
        $this->clearFormFeedback();
        $this->rowOpen = true;
    }

    public function save(CheckImport $action): void
    {
        $row = $this->row((int) $this->rowId);

        $this->submit(function () use ($action, $row) {
            $this->validate(['cells' => ['array'], 'cells.*' => ['nullable', 'string', 'max:5000']], ['cells.*' => 'Shorten this to 5,000 characters']);
            $action->fix($row, array_map(strval(...), $this->cells));
        });

        $row->refresh();

        // Still wrong: the sheet stays open and shows what is left.
        if ($row->status === ImportRowStatus::Error) {
            $this->notify('Saved, but this row still needs fixing', 'warning');

            return;
        }

        $this->rowOpen = false;
        $this->notify("Row {$row->row_number} is ready");
    }

    /** Takes the suggestion offered next to a problem. */
    public function applyFix(int $rowId, int $problem, CheckImport $action): void
    {
        $row = $this->row($rowId);
        $fix = $row->problems[$problem]['fix'] ?? null;

        if ($fix) {
            $this->attempt(fn () => $action->fix($row, $fix['values']), "Row {$row->row_number} changed");
        }
    }

    public function run(RunImport $action): void
    {
        $import = $this->import('update');

        $this->submit(function () use ($action, $import) {
            $this->validate(['starts_timer' => ['boolean'], 'review_on' => $import->kind === ImportKind::History ? ['required', 'date_format:Y-m-d', 'after_or_equal:today', 'before:+1 year'] : [], 'duplicates' => ['required', Rule::in(array_keys(DuplicateChoice::choices($import->kind)))]], ['duplicates.*' => 'Choose what to do with the ones we already have', 'review_on.*' => 'Choose a day from today on, within a year']);
            $action->handle($import, DuplicateChoice::from($this->duplicates), $this->actor(), $this->starts_timer, $import->kind === ImportKind::History ? CarbonImmutable::parse($this->review_on) : null);
        });

        $this->show = '';
        $this->resetPage();
    }

    public function continue(ContinueImport $action): void
    {
        $action->handle($this->import('update'));
        $this->notify('The import goes on');
    }

    public function undo(UndoImport $action): void
    {
        $import = $this->import('undo');

        $this->attempt(function () use ($action, $import) {
            $result = $action->handle($import, $this->actor());
            $this->show = $result['kept'] ? ImportRowStatus::Kept->value : '';
        }, 'Import undone');
        $this->resetPage();
    }

    public function render(MasterData $masterData): View
    {
        $import = $this->import('view');
        $counts = $import->counts();
        $sheets = ImportColumns::sheets($import->kind);
        $isPreview = $import->status === ImportStatus::Preview;
        $existing = $isPreview ? $import->rows()->where('status', ImportRowStatus::Ready)->where('is_existing', true)->count() : 0;

        $rows = $import->rows()->orderBy($import->kind === ImportKind::History ? 'row_number' : 'id')
            ->when($this->show === 'existing', fn ($query) => $query->where('is_existing', true)->where('status', ImportRowStatus::Ready))
            ->when(ImportRowStatus::tryFrom($this->show), fn ($query, ImportRowStatus $status) => $query->where('status', $status));

        return view('livewire.imports.show', [
            'import' => $import,
            'step' => match (true) {
                $this->toDecide !== [] => 'names',
                $import->status === ImportStatus::Mapping || $this->rematching => 2,
                $isPreview => 3,
                default => 4,
            },
            'sheets' => $sheets,
            'names' => $this->toDecide ? $this->nameOptions($import, $masterData) : [],
            'counts' => $counts,
            'total' => array_sum($counts),
            'existing' => $existing,
            'rows' => $rows->paginate(25),
            'row' => $this->rowOpen && $this->rowId ? $import->rows()->find($this->rowId) : null,
            'mayUpdate' => $this->actor()->can('update', $import),
            'mayUndo' => $import->canStillBeUndone() && $this->actor()->can('undo', $import),
        ]);
    }

    /** @return array{options: array<string, array<int, string>>, meanings: array<int, string>} */
    private function nameOptions(Import $import, MasterData $masterData): array
    {
        $names = new OldNames($import->user, $masterData);
        $lists = ['stage', 'call_status', 'lost_reason', 'disqualify_reason', ...array_diff(array_keys($this->toDecide), ['status', 'lost_reason'])];

        return [
            'options' => array_combine($lists, array_map($names->options(...), $lists)),
            'meanings' => $masterData->choices('stage')->mapWithKeys(fn ($stage) => [$stage->id => match (true) {
                $stage->system_meaning === SystemStage::Lost => 'lost_reason',
                $stage->system_meaning === SystemStage::Disqualified => 'disqualify_reason',
                $stage->system_meaning === SystemStage::Won => 'won',
                default => 'open',
            }])->all(),
        ];
    }

    private function import(string $ability): Import
    {
        $import = Import::with('user')->findOrFail($this->importId);
        $this->authorize($ability, $import);

        return $import;
    }

    private function row(int $id): ImportRow
    {
        /** @var ImportRow */
        return $this->import('update')->rows()->findOrFail($id);
    }

    private function readColumns(Import $import, WorkbookReader $reader): void
    {
        $this->mapping = $import->mapping ?? [];
        $this->columns = array_map(fn (array $sheet) => ['headings' => $sheet['headings'], 'example' => array_values($sheet['rows'])[0] ?? []], $reader->read($import->kind, Storage::path((string) $import->path)));
    }
}
