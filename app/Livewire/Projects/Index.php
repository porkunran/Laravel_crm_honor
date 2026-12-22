<?php

namespace App\Livewire\Projects;

use App\Enums\MediaKind;
use App\Enums\UnitStatus;
use App\Livewire\Concerns\WithActor;
use App\Models\Project;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Every project with its price range and how many units are left. */
#[Title('Projects')]
class Index extends Component
{
    use WithActor;

    public function mount(): void
    {
        $this->authorize('viewAny', Project::class);
    }

    public function render(): View
    {
        $mayManage = $this->actor()->can('create', Project::class);

        return view('livewire.projects.index', [
            'projects' => Project::query()->when(! $mayManage, fn ($query) => $query->where('is_draft', false))
                ->with(['locality', 'media' => fn ($query) => $query->where('kind', MediaKind::Photo)])
                ->withCount(['leads as open_leads_count' => fn ($query) => $query->open(), 'units', 'units as free_count' => fn ($query) => $query->where('status', UnitStatus::Available)])
                ->withMin('configurations', 'price_min')->withMax('configurations', 'price_max')
                ->orderByDesc('is_draft')->orderBy('name')->get(),
            'mayManage' => $mayManage,
        ]);
    }
}
