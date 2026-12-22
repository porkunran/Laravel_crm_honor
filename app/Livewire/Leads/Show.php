<?php

namespace App\Livewire\Leads;

use App\Actions\Leads\SetLeadPriority;
use App\Actions\Partners\DecidePartnerClaim;
use App\Domain\Support\MasterData;
use App\Domain\Support\Settings;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Lead;
use App\Models\User;
use App\Queries\CustomFieldAnswers;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The lead workspace: who, what's next, one-tap actions and the full history. */
#[On('lead-updated')]
class Show extends Component
{
    use WithFormFeedback;

    #[Locked]
    public int $leadId;

    public string $tab = 'activity';

    public function mount(Lead $lead): void
    {
        $this->authorize('view', $lead);
        $this->leadId = $lead->id;
    }

    public function togglePriority(SetLeadPriority $action): void
    {
        $lead = Lead::findOrFail($this->leadId);
        $this->authorize('update', $lead);

        /** @var User $actor */
        $actor = Auth::user();
        $action->handle($lead, ! $lead->is_high_priority, $actor);
        $this->dispatch('lead-updated');
    }

    public function decideClaim(bool $accept, DecidePartnerClaim $action): void
    {
        $claim = Lead::findOrFail($this->leadId)->pendingClaim()->with(['lead', 'partner'])->firstOrFail();
        $this->authorize('update', $claim);

        /** @var User $actor */
        $actor = Auth::user();

        if ($this->attempt(fn () => $action->handle($claim, $accept, $actor), $accept ? "{$claim->partner->name} has credit for this customer" : 'Claim refused')) {
            $this->dispatch('lead-updated');
        }
    }

    public function render(Settings $settings, MasterData $masterData, CustomFieldAnswers $answers): View
    {
        $lead = Lead::with([
            'customer.leads' => fn ($query) => $query->with(['project', 'stage', 'lostReason', 'disqualifyReason', 'owner'])->latest('id'),
            'project.locality', 'requirement.localities', 'requirement.purpose', 'requirement.timeline', 'stage', 'callStatus', 'source', 'owner', 'nextFollowUp.assignee',
            'previousLead.project', 'previousLead.stage', 'previousLead.lostReason', 'previousLead.disqualifyReason', 'lostReason', 'disqualifyReason', 'booking.project', 'channelPartner', 'pendingClaim.partner', 'partnerClaims', 'nextVisit', 'blockedUnits',
        ])->findOrFail($this->leadId);
        $this->authorize('view', $lead);

        /** @var User $user */
        $user = Auth::user();

        return view('livewire.leads.show', [
            'lead' => $lead,
            'canWork' => $user->can('update', $lead),
            'canEditCustomer' => $user->can('update', $lead->customer),
            'answers' => $answers->texts($lead),
            'canOpenBooking' => $lead->booking && $user->can('view', $lead->booking),
            'wonStage' => $masterData->option('stage.won')->id,
            'canAssign' => $user->can('assign', $lead),
            'isStale' => $lead->isStale($settings->integer('leads.stale_days')),
        ])->title("{$lead->customer->name} · {$lead->code}");
    }
}
