<?php

namespace App\Livewire\Leads;

use App\Enums\TimelineFilter;
use App\Models\Customer;
use App\Queries\Timeline as TimelineQuery;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The history of a customer, for one lead or all of them. */
#[On('lead-updated')]
class Timeline extends Component
{
    private const PAGE = 40;

    #[Locked]
    public int $customerId;

    #[Locked]
    public ?int $leadId = null;

    public bool $everything = false;

    public string $filter = 'all';

    public int $limit = self::PAGE;

    public function updated(): void
    {
        $this->limit = self::PAGE;
    }

    public function more(): void
    {
        $this->limit = min($this->limit + self::PAGE, 1000);
    }

    public function render(TimelineQuery $timeline): View
    {
        $customer = Customer::findOrFail($this->customerId);
        $this->authorize('view', $customer);

        $lead = $this->leadId && ! $this->everything ? $customer->leads()->findOrFail($this->leadId) : null;
        $activities = $timeline->get($lead ?? $customer, TimelineFilter::tryFrom($this->filter) ?? TimelineFilter::All, $this->limit);

        return view('livewire.leads.timeline', [
            'days' => $activities->take($this->limit)->groupBy(fn ($activity) => $activity->occurred_at->toDateString()),
            'hasMore' => $activities->count() > $this->limit,
            'leadCount' => $this->leadId ? $customer->leads()->count() : 0,
        ]);
    }
}
