<?php

namespace App\Livewire\Visits;

use App\Actions\Visits\RescheduleVisit;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Queries\VisitListQuery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Site visits by month, as a calendar or a table. Both share the filters and the summary. */
#[Title('Site visits')]
#[On('lead-updated')]
class Index extends Component
{
    use WithActor, WithFormFeedback, WithPagination;

    public const VIEWS = ['calendar' => 'Calendar', 'table' => 'Table'];

    #[Url(except: 'calendar')]
    public string $view = 'calendar';

    /** The chosen day; its month is what both views show. */
    #[Url(except: '')]
    public string $date = '';

    #[Url(except: '')]
    public string $project = '';

    #[Url(except: '')]
    public string $person = '';

    public function mount(): void
    {
        $this->authorize('viewAny', SiteVisit::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function pick(string $date): void
    {
        $this->date = $date;
    }

    public function shift(int $months): void
    {
        $this->date = $this->day()->startOfMonth()->addMonths($months)->toDateString();
        $this->resetPage();
    }

    public function shiftWeek(int $weeks): void
    {
        $this->date = $this->day()->addWeeks($weeks)->toDateString();
        $this->resetPage();
    }

    public function today(): void
    {
        $this->date = '';
        $this->resetPage();
    }

    /** Dropped on another day in the calendar; the time stays the same. */
    public function moveTo(int $id, string $date, RescheduleVisit $action): void
    {
        $visit = SiteVisit::with(['lead', 'followUp'])->findOrFail($id);
        $this->authorize('update', $visit);
        abort_unless($this->isDate($date), 404);

        $at = CarbonImmutable::parse($date)->setTimeFrom($visit->scheduled_at);

        if ($at->equalTo($visit->scheduled_at)) {
            return;
        }

        if ($at->isPast()) {
            $this->notify('Choose a day from today on. To set another time, open the visit and press Move.', 'warning');

            return;
        }

        $this->attempt(fn () => $action->handle($visit, $at, $this->actor()), "Visit moved to {$at->format('d/m/Y')}");
    }

    public function render(VisitListQuery $visits): View
    {
        $viewer = $this->actor();
        $day = $this->day();
        $project = (int) $this->project ?: null;
        $person = (int) $this->person ?: null;
        $isCalendar = $this->view !== 'table';
        [$from, $to] = [$day->startOfMonth()->startOfWeek(), $day->endOfMonth()->endOfWeek()];

        return view('livewire.visits.index', [
            'day' => $day,
            'days' => collect(range(0, (int) $from->diffInDays($to)))->map(fn (int $offset) => $from->addDays($offset)),
            'byDay' => $isCalendar ? $visits->between($viewer, $from, $to, $project, $person)->get()->groupBy(fn (SiteVisit $visit) => $visit->scheduled_at->toDateString()) : collect(),
            'rows' => $isCalendar ? null : $visits->between($viewer, $day->startOfMonth(), $day->endOfMonth(), $project, $person)->paginate(50),
            'waiting' => $visits->overdue($viewer),
            'summary' => $visits->summary($viewer, $day, $project, $person),
            'projects' => Project::query()->where('is_draft', false)->orderBy('name')->pluck('name', 'id')->all(),
            'people' => $viewer->can(PermissionName::ViewTeam->value) ? User::query()->visibleTo($viewer)->orderBy('name')->pluck('name', 'id')->all() : [],
            'exportUrl' => $viewer->can('export', SiteVisit::class) ? route('visits.export', array_filter(['month' => $day->format('Y-m'), 'project' => $project, 'person' => $person])) : null,
        ]);
    }

    private function day(): CarbonImmutable
    {
        return $this->isDate($this->date) ? CarbonImmutable::parse($this->date) : CarbonImmutable::today();
    }

    private function isDate(string $date): bool
    {
        return CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d');
    }
}
