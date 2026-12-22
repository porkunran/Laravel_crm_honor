<?php

namespace App\Livewire\FollowUps;

use App\Actions\FollowUps\RescheduleFollowUp;
use App\Enums\PermissionName;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\FollowUp;
use App\Models\User;
use App\Queries\FollowUpAgenda;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Follow-ups')]
#[On('lead-updated')]
class Index extends Component
{
    use WithActor, WithFormFeedback;

    public const VIEWS = ['list' => 'Day', 'week' => 'Week', 'month' => 'Month'];

    #[Url(except: 'list')]
    public string $view = 'list';

    #[Url(except: '')]
    public string $date = '';

    #[Url(except: '')]
    public ?string $person = '';

    public function mount(): void
    {
        $this->authorize('viewAny', FollowUp::class);
    }

    public function pick(string $date): void
    {
        $this->date = $date;
        $this->view = 'list';
    }

    public function shift(int $step): void
    {
        $day = $this->day();
        $this->date = ($this->view === 'month' ? $day->startOfMonth()->addMonths($step) : $day->addWeeks($step))->toDateString();
    }

    public function today(): void
    {
        $this->date = '';
    }

    /** Dropped on another day in the calendar: the same as Move, at the same time of day. */
    public function moveTo(int $id, string $date, RescheduleFollowUp $action): void
    {
        $followUp = FollowUp::with('lead')->findOrFail($id);
        $this->authorize('update', $followUp);
        abort_unless(CarbonImmutable::canBeCreatedFromFormat($date, 'Y-m-d'), 404);

        $at = CarbonImmutable::parse($date)->setTimeFrom($followUp->due_at);

        if ($at->equalTo($followUp->due_at)) {
            return;
        }

        if ($at->isPast()) {
            $this->notify($at->isToday() ? "It is already past {$at->format('g:i a')} today. Open the day and press Move to choose another time." : 'Choose a day from today on', 'warning');

            return;
        }

        $this->attempt(fn () => $action->handle($followUp, $at, $this->actor()), "Follow-up moved to {$at->format('d/m/Y, g:i a')}");
    }

    public function render(FollowUpAgenda $agenda): View
    {
        /** @var User $user */
        $user = Auth::user();
        $day = $this->day();
        $person = (int) $this->person ?: null;
        $isManager = $user->can(PermissionName::ViewTeam->value);

        [$from, $to] = $this->view === 'month'
            ? [$day->startOfMonth()->startOfWeek(), $day->endOfMonth()->endOfWeek()]
            : [$day->startOfWeek(), $day->endOfWeek()];

        return view('livewire.follow-ups.index', [
            'day' => $day,
            'days' => collect(range(0, (int) $from->diffInDays($to)))->map(fn (int $offset) => $from->addDays($offset)),
            'counts' => $agenda->countsByDay($user, $from, $to, $person),
            'byDay' => $this->view === 'month' ? $agenda->calendar($user, $from, $to, $person) : collect(),
            'overdue' => $agenda->overdue($user, $person),
            'due' => match ($this->view) {
                'list' => $agenda->due($user, $day->startOfDay(), $day->endOfDay(), $person),
                'week' => $agenda->due($user, $from, $to, $person),
                default => collect(),
            },
            'done' => $this->view === 'list' ? $agenda->done($user, $day, $person) : collect(),
            'people' => $isManager ? User::query()->visibleTo($user)->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
    }

    private function day(): CarbonImmutable
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $this->date) === 1 && strtotime($this->date) ? CarbonImmutable::parse($this->date) : CarbonImmutable::today();
    }
}
