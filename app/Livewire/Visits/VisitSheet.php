<?php

namespace App\Livewire\Visits;

use App\Actions\Activities\LogWhatsAppOpened;
use App\Actions\Visits\CheckInVisit;
use App\Actions\Visits\ConfirmVisit;
use App\Actions\Visits\EndVisitEarly;
use App\Actions\Visits\RescheduleVisit;
use App\Actions\Visits\ScheduleVisit;
use App\Livewire\Concerns\WithLeadSheet;
use App\Livewire\Concerns\WithNextStep;
use App\Mail\VisitMessage;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Rules\VisitRules;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Plans a site visit for a lead, or works the one that is planned: confirm, move, arrived, no-show, cancel. */
class VisitSheet extends Component
{
    use WithLeadSheet, WithNextStep;

    public const LABELS = ['picked' => 'Lead', 'project_id' => 'Project', 'next_date' => 'Visit date', 'next_time' => 'Time', 'visitors' => 'People coming', 'pickup' => 'Travel', 'pickup_address' => 'Pickup address', 'note' => 'Note', 'reason' => 'Why'];

    /** pick: choose the lead first. plan: a new visit. view, move and cancel: the planned one. */
    #[Locked]
    public string $mode = 'plan';

    /** Just marked as no-show, so the sheet asks for a new date. */
    #[Locked]
    public bool $missed = false;

    public ?int $picked = null;

    public ?int $project_id = null;

    public string $visitors = '2';

    public string $pickup = 'own';

    public string $pickup_address = '';

    public string $note = '';

    public string $reason = '';

    /** @var list<int|string> the customer's other leads seen on the same trip */
    public array $also = [];

    #[On('open-visit')]
    public function show(int $lead): void
    {
        $record = $this->openFor($lead);
        $this->begin($record->nextVisit()->exists() ? 'view' : 'plan');
    }

    /** From the calendar: the day is known, the lead is not. */
    #[On('plan-visit')]
    public function plan(?string $date = null): void
    {
        $this->authorize('viewAny', SiteVisit::class);
        $this->leadId = null;
        $this->clearFormFeedback();
        $this->begin('pick', preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) === 1 ? $date : null);
        $this->open = true;
    }

    public function updatedPicked(?int $value): void
    {
        if ($this->mode === 'pick' && $value) {
            $date = $this->next_date;
            $record = $this->openFor($value);
            $this->begin($record->nextVisit()->exists() ? 'view' : 'plan', $date);
        }
    }

    public function switchTo(string $mode): void
    {
        abort_unless(in_array($mode, ['view', 'move', 'cancel'], true), 404);
        $visit = $this->visit();
        $this->begin($mode);

        if ($mode === 'move') {
            $this->next_date = $visit->scheduled_at->isPast() ? null : $visit->scheduled_at->toDateString();
            $this->next_time = $visit->scheduled_at->format('H:i');
        }
    }

    public function save(ScheduleVisit $schedule, RescheduleVisit $reschedule, EndVisitEarly $end): void
    {
        $message = match ($this->mode) {
            'plan' => $this->schedule($schedule),
            'move' => $this->move($reschedule),
            'cancel' => $this->cancel($end),
            default => $this->askForLead(),
        };

        $this->saved($message);
    }

    public function confirm(ConfirmVisit $action): void
    {
        $visit = $this->visit();

        if ($this->attempt(fn () => $action->handle($visit, $this->actor()), 'Visit confirmed')) {
            $this->dispatch('lead-updated');
        }
    }

    /** The place is passed only if the phone's owner allowed it. */
    public function checkIn(CheckInVisit $action, mixed $latitude = null, mixed $longitude = null): void
    {
        $visit = $this->visit();
        $located = is_numeric($latitude) && is_numeric($longitude);

        if ($this->attempt(fn () => $action->handle($visit, $this->actor(), $located ? (float) $latitude : null, $located ? (float) $longitude : null), 'Marked as arrived')) {
            $this->dispatch('lead-updated');
        }
    }

    public function noShow(EndVisitEarly $action): void
    {
        $visit = $this->visit();

        if ($this->attempt(fn () => $action->noShow($visit, $this->actor()), 'Marked as no-show')) {
            $this->begin('plan');
            $this->missed = true;
            $this->visitors = (string) $visit->visitors;
            $this->pickup = $visit->pickup->value;
            $this->pickup_address = (string) $visit->pickup_address;
            $this->dispatch('lead-updated');
        }
    }

    public function feedback(): void
    {
        $visit = $this->visit();
        $this->open = false;
        $this->dispatch('open-visit-feedback', visit: $visit->id);
    }

    public function whatsApp(LogWhatsAppOpened $action): void
    {
        $visit = $this->visit();
        $kind = match (true) {
            $visit->scheduled_at->isToday() => 'today',
            $visit->scheduled_at->isTomorrow() => 'tomorrow',
            default => 'planned',
        };

        $this->dispatch('open-link', url: $action->handle($visit->lead, VisitMessage::wording($visit, $kind), $this->actor()));
        $this->notify('WhatsApp opened. Press Send there.');
    }

    public function render(): View
    {
        $lead = $this->open && $this->leadId ? $this->lead() : null;
        $visit = $lead && in_array($this->mode, ['view', 'move', 'cancel'], true) ? $lead->nextVisit()->with(['customer', 'project', 'assignee'])->first() : null;

        return view('livewire.visits.visit-sheet', [
            'lead' => $lead,
            'visit' => $visit,
            'choices' => $this->open && $this->mode === 'pick' ? $this->leadChoices() : [],
            'projects' => $lead && $this->mode === 'plan' && ! $lead->project_id ? Project::query()->takingEnquiries()->orderBy('name')->pluck('name', 'id')->all() : [],
            'others' => $lead && $this->mode === 'plan' ? $this->otherLeads($lead) : [],
        ]);
    }

    private function schedule(ScheduleVisit $action): string
    {
        $lead = $this->lead();

        $this->submit(function () use ($lead, $action) {
            $data = $this->validate($this->nextStepRules() + VisitRules::plan($this->pickup), VisitRules::messages() + $this->nextStepMessages());

            return $action->handle($lead, $this->nextAt(), [
                'project_id' => $lead->project_id ?? $data['project_id'], 'visitors' => (int) $data['visitors'], 'pickup' => $data['pickup'],
                'pickup_address' => $data['pickup'] === 'cab' ? $data['pickup_address'] : null, 'note' => $data['note'],
            ], $this->actor(), array_map(intval(...), $data['also'] ?? []));
        });

        return 'Site visit planned';
    }

    private function move(RescheduleVisit $action): string
    {
        $visit = $this->visit();

        $this->submit(function () use ($visit, $action) {
            $this->validate(['reason' => ['nullable', 'string', 'max:500']] + $this->nextStepRules(), ['reason.max' => 'Shorten this to 500 characters'] + $this->nextStepMessages());

            return $action->handle($visit, $this->nextAt(), $this->actor(), $this->reason);
        });

        return 'Visit moved';
    }

    private function cancel(EndVisitEarly $action): string
    {
        $visit = $this->visit();

        $this->submit(function () use ($visit, $action) {
            $this->validate(['reason' => ['required', 'string', 'max:500']], ['reason.*' => 'Write why, in up to 500 characters']);

            return $action->cancel($visit, $this->reason, $this->actor());
        });

        return 'Visit cancelled. A call to fix a new date is planned.';
    }

    private function askForLead(): never
    {
        $this->submit(fn () => $this->validate(['picked' => ['required']], ['picked.*' => 'Choose the lead from the list']));

        abort(404);
    }

    private function begin(string $mode, ?string $date = null): void
    {
        $this->reset('picked', 'project_id', 'visitors', 'pickup', 'pickup_address', 'note', 'reason', 'also', 'missed');
        $this->resetNextStep('pick');
        $this->next_date = $date;
        $this->next_time = '11:00';
        $this->clearFormFeedback();
        $this->mode = $mode;
    }

    /** The lead's planned visit, with access checked on every request. */
    private function visit(): SiteVisit
    {
        $visit = $this->lead()->nextVisit()->with(['lead.customer', 'customer', 'project', 'assignee', 'followUp'])->firstOrFail();
        $this->authorize('update', $visit);

        return $visit;
    }

    /** @return array<int, string> */
    private function leadChoices(): array
    {
        return Lead::query()->open()->visibleTo($this->actor())->with(['customer', 'project'])->latest('id')->limit(500)->get()
            ->mapWithKeys(fn (Lead $lead) => [$lead->id => "{$lead->customer->name} · {$lead->projectName()}"])->all();
    }

    /** @return array<int, string> */
    private function otherLeads(Lead $lead): array
    {
        return $lead->customer->leads()->open()->visibleTo($this->actor())->whereKeyNot($lead->id)->whereDoesntHave('nextVisit')->with('project')->get()
            ->mapWithKeys(fn (Lead $other) => [$other->id => $other->projectName()])->all();
    }
}
