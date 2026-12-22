<?php

namespace App\Domain\Leads;

use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Support\Collection;

final class ManagerResolver
{
    /** The person's team manager; an admin when there is no active manager other than themselves. */
    public function for(?User $person): ?User
    {
        $manager = $person?->team()->first()?->manager()->where('is_active', true)->first();

        return $manager && ! $manager->is($person) ? $manager : $this->admins()->reject(fn (User $admin) => $admin->is($person))->first() ?? $this->admins()->first();
    }

    /** @return Collection<int, User> everyone who can hand out a lead that has no owner */
    public function all(): Collection
    {
        return User::query()->role([RoleName::Manager->value, RoleName::Admin->value])->where('is_active', true)->orderBy('id')->get();
    }

    /** @return Collection<int, User> */
    private function admins(): Collection
    {
        return User::query()->role(RoleName::Admin->value)->where('is_active', true)->orderBy('id')->get();
    }
}
