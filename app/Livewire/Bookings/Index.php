<?php

namespace App\Livewire\Bookings;

use App\Domain\Bookings\RequiredDocuments;
use App\Livewire\Concerns\WithActor;
use App\Models\Booking;
use App\Models\Project;
use App\Queries\BookingListQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Bookings')]
class Index extends Component
{
    use WithActor, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'active')]
    public string $show = 'active';

    #[Url(except: '')]
    public string $project = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Booking::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function choose(string $chip): void
    {
        $this->show = array_key_exists($chip, BookingListQuery::CHIPS) ? $chip : 'active';
        $this->resetPage();
    }

    public function render(BookingListQuery $bookings, RequiredDocuments $documents): View
    {
        return view('livewire.bookings.index', [
            'bookings' => $bookings->get($this->actor(), $this->show, $this->search, (int) $this->project ?: null)
                ->with(['customer', 'project', 'milestones', 'payments', 'documents', 'loan', 'lead.owner'])->paginate(25),
            'counts' => $bookings->counts($this->actor()),
            'projects' => Project::query()->whereIn('id', Booking::query()->select('project_id'))->orderBy('name')->pluck('name', 'id')->all(),
            'documents' => $documents,
        ]);
    }
}
