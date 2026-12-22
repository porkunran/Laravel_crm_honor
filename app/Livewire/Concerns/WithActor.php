<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** The signed-in person, for the Actions a component calls. */
trait WithActor
{
    protected function actor(): User
    {
        /** @var User */
        return Auth::user();
    }
}
