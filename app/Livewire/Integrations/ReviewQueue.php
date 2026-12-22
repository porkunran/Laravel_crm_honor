<?php

namespace App\Livewire\Integrations;

use App\Actions\Integrations\ResolveInboundEvent;
use App\Domain\Intake\EventPreview;
use App\Enums\EventStatus;
use App\Livewire\Concerns\WithActor;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\InboundEvent;
use App\Models\LeadSource;
use App\Models\Project;
use App\Rules\CustomerRules;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;

/** Arrivals the CRM couldn't turn into a lead, so no enquiry is lost; and the ones it left out. */
#[On('integrations-changed')]
class ReviewQueue extends Component
{
    use WithActor, WithFormFeedback, WithPagination;

    public const LABELS = ['name' => 'Name', 'mobile' => 'Mobile', 'email' => 'Email', 'source_id' => 'Source', 'project_id' => 'Project', 'message' => 'Message'];

    public string $show = 'review';

    public bool $open = false;

    #[Locked]
    public ?int $eventId = null;

    public string $name = '';

    public string $mobile = '';

    public string $email = '';

    public ?int $source_id = null;

    public ?int $project_id = null;

    public string $message = '';

    public function mount(): void
    {
        $this->authorize('viewAny', InboundEvent::class);
    }

    public function updatedShow(): void
    {
        $this->resetPage('review');
    }

    public function view(int $id): void
    {
        $this->eventId = $id;
        $event = $this->event();
        $preview = EventPreview::of($event);
        [$this->name, $this->mobile, $this->email] = [$preview->name, $preview->mobile, $preview->email];
        $this->message = '';
        $this->project_id = $event->form?->project_id;
        $this->source_id = $event->source_key ? LeadSource::firstWhere('system_key', $event->source_key)?->id : null;
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function save(ResolveInboundEvent $action): void
    {
        $event = $this->event();

        $lead = $this->submit(function () use ($action, $event) {
            $data = $this->validate(CustomerRules::rules() + [
                'source_id' => ['required', Rule::exists('lead_sources', 'id')->whereNull('deleted_at')],
                'project_id' => ['nullable', Rule::in(Project::query()->takingEnquiries()->pluck('id')->all())],
                'message' => ['nullable', 'string', 'max:2000'],
            ], CustomerRules::messages() + ['source_id.*' => 'Choose the source', 'project_id.*' => 'Choose a project from the list', 'message.*' => 'Shorten the message to 2,000 characters']);

            return $action->saveAsLead($event, ['email' => $data['email'] ?: null, 'message' => $data['message'] ?: null, 'project_unknown' => $this->project_id === null] + $data, $this->actor());
        });

        $this->done("Saved as lead {$lead->code}");
    }

    public function tryAgain(int $id, ResolveInboundEvent $action): void
    {
        $this->eventId = $id;
        $event = $this->event();

        if ($this->attempt(fn () => $action->tryAgain($event), 'Reading it again')) {
            $this->open = false;
            $this->dispatch('integrations-changed');
        }
    }

    public function ignore(int $id, ResolveInboundEvent $action): void
    {
        $this->eventId = $id;
        $event = $this->event();

        if ($this->attempt(fn () => $action->ignore($event, $this->actor()), 'Left out. It stays under Ignored for 30 days.')) {
            $this->open = false;
            $this->dispatch('integrations-changed');
        }
    }

    public function render(): View
    {
        $status = $this->show === 'ignored' ? EventStatus::Ignored : EventStatus::Review;
        $event = $this->open && $this->eventId ? $this->event() : null;

        return view('livewire.integrations.review-queue', [
            'events' => InboundEvent::query()->with('integration')->where('status', $status)->latest('received_at')->latest('id')->paginate(10, pageName: 'review'),
            'waiting' => InboundEvent::query()->where('status', EventStatus::Review)->count(),
            'event' => $event,
            'preview' => $event ? EventPreview::of($event) : null,
            'sources' => $event ? LeadSource::query()->where('is_active', true)->orderBy('sort_order')->pluck('name', 'id')->all() : [],
            'projects' => $event ? Project::query()->takingEnquiries()->orderBy('name')->pluck('name', 'id')->all() : [],
        ]);
    }

    private function event(): InboundEvent
    {
        $event = InboundEvent::with(['integration', 'form'])->findOrFail($this->eventId);
        $this->authorize('update', $event);

        return $event;
    }

    private function done(string $message): void
    {
        $this->open = false;
        $this->notify($message);
        $this->dispatch('integrations-changed');
    }
}
