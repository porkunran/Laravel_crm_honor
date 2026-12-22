<?php

namespace App\Livewire\Imports;

use App\Actions\Imports\CheckImport;
use App\Actions\Imports\ContinueImport;
use App\Actions\Imports\RunImport;
use App\Actions\Imports\UndoImport;
use App\Domain\Imports\ImportColumns;
use App\Domain\Imports\WorkbookReader;
use App\Enums\DuplicateChoice;
use App\Enums\ImportRowStatus;
use App\Enums\ImportStatus;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Import;
use App\Models\ImportRow;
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
        $this->readColumns($import, $reader);
        $this->rematching = true;
    }

    public function check(CheckImport $action): void
    {
        $import = $this->import('update');

        $this->submit(function () use ($action, $import) {
            $this->validate(['mapping' => ['array'], 'mapping.*' => ['array'], 'mapping.*.*' => ['nullable', 'integer', 'min:0']]);
            $action->handle($import, array_map(fn (array $fields) => array_map(fn (mixed $column) => $column === '' || $column === null ? null : (int) $column, $fields), $this->mapping), $this->actor());
        });

        $this->reset('rematching', 'columns', 'show');
        $this->resetPage();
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
            $this->validate(['starts_timer' => ['boolean'], 'duplicates' => ['required', Rule::in(array_keys(DuplicateChoice::choices($import->kind)))]], ['duplicates.*' => 'Choose what to do with the ones we already have']);
            $action->handle($import, DuplicateChoice::from($this->duplicates), $this->actor(), $this->starts_timer);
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

    public function render(): View
    {
        $import = $this->import('view');
        $counts = $import->counts();
        $sheets = ImportColumns::sheets($import->kind);
        $isPreview = $import->status === ImportStatus::Preview;
        $existing = $isPreview ? $import->rows()->where('status', ImportRowStatus::Ready)->where('is_existing', true)->count() : 0;

        $rows = $import->rows()->orderBy('id')
            ->when($this->show === 'existing', fn ($query) => $query->where('is_existing', true)->where('status', ImportRowStatus::Ready))
            ->when(ImportRowStatus::tryFrom($this->show), fn ($query, ImportRowStatus $status) => $query->where('status', $status));

        return view('livewire.imports.show', [
            'import' => $import,
            'step' => match (true) {
                $import->status === ImportStatus::Mapping || $this->rematching => 2,
                $isPreview => 3,
                default => 4,
            },
            'sheets' => $sheets,
            'counts' => $counts,
            'total' => array_sum($counts),
            'existing' => $existing,
            'rows' => $rows->paginate(25),
            'row' => $this->rowOpen && $this->rowId ? $import->rows()->find($this->rowId) : null,
            'mayUpdate' => $this->actor()->can('update', $import),
            'mayUndo' => $import->canStillBeUndone() && $this->actor()->can('undo', $import),
        ]);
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
