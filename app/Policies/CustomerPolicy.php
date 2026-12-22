<?php

namespace App\Policies;

use App\Enums\PermissionName;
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

    /** Their owner, or whoever is working an open lead with them. Admins also those who have neither. */
    public function update(User $actor, Customer $customer): bool
    {
        return $customer->erased_at === null && ($actor->can(PermissionName::ManageUsers->value) || User::withTrashed()->visibleTo($actor)->whereKey($customer->owner_id)->exists()
            || $customer->leads()->open()->visibleTo($actor)->exists());
    }

    /** Removing personal data when the customer asks for it. The record itself stays, so reports still add up. */
    public function erase(User $actor, Customer $customer): bool
    {
        return $customer->erased_at === null && $actor->can(PermissionName::EraseCustomers->value);
    }

    /** No customer is ever lost. */
    public function delete(User $actor, Customer $customer): bool
    {
        return false;
    }
}
