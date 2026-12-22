<?php

namespace App\Livewire\Imports;

use App\Actions\Imports\StartImport;
use App\Enums\ImportKind;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Import;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/** Step 1 of an import, the upload, and the imports done before. */
#[Title('Import from Excel')]
class Index extends Component
{
    use WithActor, WithFileUploads, WithFormFeedback, WithPagination;

    #[Url(except: 'leads')]
    public string $kind = 'leads';

    public mixed $file = null;

    public function mount(): void
    {
        $this->authorize('viewAny', Import::class);

        if ($this->actor()->cannot('create', [Import::class, $this->kind()])) {
            $this->kind = ImportKind::Leads->value;
        }
    }

    public function upload(StartImport $action): void
    {
        $this->authorize('create', [Import::class, $this->kind()]);

        $import = $this->submit(function () use ($action) {
            $this->validate(['file' => ['required', 'file', 'extensions:xlsx,csv', 'max:10240']], ['file.*' => 'Choose an .xlsx or .csv file under 10 MB']);

            return $action->handle($this->kind(), $this->file, $this->actor());
        });

        $this->redirectRoute('imports.show', $import);
    }

    public function render(): View
    {
        $actor = $this->actor();

        return view('livewire.imports.index', [
            'current' => $this->kind(),
            'kinds' => collect(ImportKind::cases())->filter(fn (ImportKind $kind) => $actor->can('create', [Import::class, $kind]))->mapWithKeys(fn (ImportKind $kind) => [$kind->value => $kind->label()])->all(),
            'imports' => Import::query()->with('user')->when($actor->cannot(PermissionName::ManageUsers->value), fn ($query) => $query->where('user_id', $actor->id))
                ->withCount(['rows', 'rows as done_count' => fn ($query) => $query->whereIn('status', ['imported', 'updated']), 'rows as error_count' => fn ($query) => $query->whereIn('status', ['error', 'failed'])])
                ->latest('id')->paginate(10),
        ]);
    }

    private function kind(): ImportKind
    {
        return ImportKind::tryFrom($this->kind) ?? ImportKind::Leads;
    }
}
