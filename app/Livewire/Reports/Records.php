<?php

namespace App\Livewire\Reports;

use App\Domain\Reports\RecordRequest;
use App\Domain\Support\Money;
use App\Enums\Measure;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithActor;
use App\Models\Lead;
use App\Queries\LeadFacts;
use App\Queries\RecordList;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** The list behind a number of a report. */
#[Title('Report list')]
class Records extends Component
{
    use WithActor, WithPagination;

    #[Url]
    public string $measure = 'leads';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    #[Url(except: '')]
    public string $project = '';

    #[Url(except: '')]
    public string $source = '';

    #[Url(except: '')]
    public string $person = '';

    /** @var array<string, string> */
    #[Url(except: [])]
    public array $facts = [];

    public function mount(): void
    {
        $this->authorize('viewAny', Lead::class);
    }

    public function render(RecordList $records, LeadFacts $facts): View
    {
        $viewer = $this->actor();
        $request = RecordRequest::read($this->only(['measure', 'from', 'to', 'project', 'source', 'person', 'facts']), $viewer);
        $query = $records->get($request->measure, $request->scope, $request->period, $request->facts);
        $page = $query->clone()->paginate(50);

        return view('livewire.reports.records', [
            'request' => $request,
            'about' => $request->describe($facts),
            'page' => $page,
            'rows' => $page->getCollection()->map(fn ($record) => $records->row($record, $request->measure, $viewer)),
            'value' => $request->measure === Measure::BookingValue ? Money::full((int) $query->clone()->withoutEagerLoads()->reorder()->sum('bookings.agreement_value')) : null,
            'exportUrl' => $viewer->can(PermissionName::ViewTeam->value) ? route('reports.export', $request->query()) : null,
        ]);
    }
}
