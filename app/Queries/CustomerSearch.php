<?php

namespace App\Queries;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** Finds customers by part of a name, mobile or email. */
final class CustomerSearch
{
    /** @return Collection<int, Customer> */
    public function find(User $viewer, string $search, int $limit = 8): Collection
    {
        return Customer::query()->visibleTo($viewer)->where(fn (Builder $query) => self::apply($query, $search))
            ->with(['leads' => fn ($query) => $query->with(['stage', 'project'])->latest('id')])->orderBy('name')->limit($limit)->get();
    }

    /** @param  Builder<Customer>  $query */
    public static function apply(Builder $query, string $search): void
    {
        $text = addcslashes(trim($search), '%_\\');
        $digits = preg_replace('/\D/', '', $search);

        // "98400 12345" and "+91 98400" are phone searches; anything with letters is not.
        if (strlen((string) $digits) >= 3 && preg_match('/^[\d\s+()-]+$/', $search) === 1) {
            $query->where('primary_phone', 'like', "%{$digits}%");

            return;
        }

        $query->where(fn (Builder $query) => $query->where('name', 'like', "%{$text}%")->orWhere('email', 'like', "{$text}%"));
    }
}
