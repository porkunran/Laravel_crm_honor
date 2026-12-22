<?php

namespace App\Livewire\Concerns;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/** A sheet that acts on one lead. Opened from any screen by an event; tells the screen when it saved. */
trait WithLeadSheet
{
    use WithFormFeedback;

    public bool $open = false;

    #[Locked]
    public ?int $leadId = null;

    protected function openFor(int $leadId): Lead
    {
        $lead = Lead::findOrFail($leadId);
        $this->authorize('update', $lead);

        $this->leadId = $lead->id;
        $this->clearFormFeedback();
        $this->open = true;

        return $lead;
    }

    /** The lead being acted on, with access checked again on every request. */
    protected function lead(): Lead
    {
        $lead = Lead::with(['customer', 'project', 'requirement.localities', 'stage', 'callStatus', 'owner', 'nextFollowUp', 'source', 'partnerClaims'])->findOrFail($this->leadId);
        $this->authorize('update', $lead);

        return $lead;
    }

    protected function saved(string $message): void
    {
        $this->open = false;
        $this->notify($message);
        $this->dispatch('lead-updated');
    }

    protected function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
