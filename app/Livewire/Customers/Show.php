<?php

namespace App\Livewire\Customers;

use App\Actions\Customers\SetDoNotContact;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** Everything about one customer: contact details, every lead, and the whole history. */
#[On('lead-updated')]
class Show extends Component
{
    use WithFormFeedback;

    #[Locked]
    public int $customerId;

    public bool $confirmOptOut = false;

    public function mount(Customer $customer): void
    {
        $this->authorize('view', $customer);
        $this->customerId = $customer->id;
    }

    public function setDoNotContact(bool $on, SetDoNotContact $action): void
    {
        $customer = Customer::findOrFail($this->customerId);
        $this->authorize('update', $customer);

        /** @var User $actor */
        $actor = Auth::user();
        $action->handle($customer, $on, $actor);

        $this->confirmOptOut = false;
        $this->notify($on ? 'Marked do not contact. Open leads were closed.' : 'This customer can be contacted again');
        $this->dispatch('lead-updated');
    }

    public function render(): View
    {
        $customer = Customer::with([
            'owner',
            'leads' => fn ($query) => $query->with(['customer', 'project', 'requirement.localities', 'stage', 'callStatus', 'source', 'partnerClaims', 'owner', 'nextFollowUp', 'lostReason', 'disqualifyReason'])->latest('id'),
        ])->findOrFail($this->customerId);
        $this->authorize('view', $customer);

        return view('livewire.customers.show', ['customer' => $customer, 'canEdit' => (bool) Auth::user()?->can('update', $customer)])->title($customer->name);
    }
}
