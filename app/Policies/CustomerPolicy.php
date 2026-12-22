<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $actor): bool
    {
        return true;
    }

    public function view(User $actor, Customer $customer): bool
    {
        return Customer::query()->visibleTo($actor)->whereKey($customer->id)->exists();
    }

    /** Their owner, or whoever is working an open lead with them. */
    public function update(User $actor, Customer $customer): bool
    {
        return User::withTrashed()->visibleTo($actor)->whereKey($customer->owner_id)->exists()
            || $customer->leads()->open()->visibleTo($actor)->exists();
    }

    /** No customer is ever lost. */
    public function delete(User $actor, Customer $customer): bool
    {
        return false;
    }
}
