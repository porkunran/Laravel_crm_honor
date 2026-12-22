<?php

namespace App\Actions\Leads;

use App\Models\SavedFilter;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SaveLeadFilter
{
    /** @param  array<string, string>  $filters */
    public function handle(User $user, string $name, array $filters): SavedFilter
    {
        return DB::transaction(fn () => SavedFilter::updateOrCreate(['user_id' => $user->id, 'name' => trim($name)], ['filters' => $filters]));
    }
}
