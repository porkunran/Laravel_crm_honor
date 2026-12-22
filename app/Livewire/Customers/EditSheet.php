<?php

namespace App\Livewire\Customers;

use App\Actions\Customers\UpdateCustomer;
use App\Domain\Support\PhoneNumber;
use App\Livewire\Concerns\WithFormFeedback;
use App\Models\Customer;
use App\Models\User;
use App\Rules\CustomerRules;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class EditSheet extends Component
{
    use WithFormFeedback;

    public const LABELS = ['name' => 'Name', 'mobile' => 'Mobile number', 'email' => 'Email'];

    public bool $open = false;

    #[Locked]
    public ?int $customerId = null;

    public string $name = '';

    public string $mobile = '';

    public string $email = '';

    #[On('open-customer-edit')]
    public function show(int $customer): void
    {
        $this->customerId = $customer;
        $record = $this->customer();

        $this->name = $record->name;
        $this->mobile = PhoneNumber::display($record->primary_phone);
        $this->email = (string) $record->email;
        $this->clearFormFeedback();
        $this->open = true;
    }

    public function updated(string $property): void
    {
        if (array_key_exists($property, self::LABELS)) {
            $this->validateOnly($property, CustomerRules::rules($this->customer()), CustomerRules::messages());
        }
    }

    public function save(UpdateCustomer $action): void
    {
        $customer = $this->customer();

        /** @var User $actor */
        $actor = Auth::user();
        $this->submit(fn () => $action->handle($customer, $this->validate(CustomerRules::rules($customer), CustomerRules::messages()), $actor));

        $this->open = false;
        $this->notify('Details saved');
        $this->dispatch('lead-updated');
    }

    public function render(): View
    {
        return view('livewire.customers.edit-sheet');
    }

    private function customer(): Customer
    {
        $customer = Customer::findOrFail($this->customerId);
        $this->authorize('update', $customer);

        return $customer;
    }
}
