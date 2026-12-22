<?php

namespace App\Livewire\Customers;

use App\Actions\Customers\EraseCustomer;
use App\Actions\Customers\SetDoNotContact;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Customer;
use App\Models\User;
use App\Queries\CustomFieldAnswers;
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

    public bool $confirmErase = false;

    /** Typed to confirm: erasing cannot be undone. */
    public string $eraseWord = '';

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

    public function erase(EraseCustomer $action): void
    {
        $customer = Customer::findOrFail($this->customerId);
        $this->authorize('erase', $customer);
        $this->validate(['eraseWord' => ['required', 'in:ERASE']], ['eraseWord.*' => 'Type ERASE in capitals to confirm']);

        /** @var User $actor */
        $actor = Auth::user();

        if ($this->attempt(fn () => $action->handle($customer, $actor), 'Personal data erased')) {
            $this->dispatch('lead-updated');
        }

        $this->reset('confirmErase', 'eraseWord');
    }

    public function render(CustomFieldAnswers $answers): View
    {
        $customer = Customer::with([
            'owner', 'consents' => fn ($query) => $query->with('recorder')->orderBy('given_at'),
            'leads' => fn ($query) => $query->with(['customer', 'project', 'requirement.localities', 'stage', 'callStatus', 'source', 'partnerClaims', 'owner', 'nextFollowUp', 'lostReason', 'disqualifyReason'])->latest('id'),
        ])->findOrFail($this->customerId);
        $this->authorize('view', $customer);

        return view('livewire.customers.show', [
            'customer' => $customer,
            'canEdit' => (bool) Auth::user()?->can('update', $customer),
            'canErase' => (bool) Auth::user()?->can('erase', $customer),
            'answers' => $answers->texts($customer),
        ])->title($customer->name);
    }
}
