<?php

namespace App\Actions\Activities;

use App\Enums\ActivityType;
use App\Models\Activity;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;

class AddNote
{
    public function __construct(private readonly LogActivity $log) {}

    public function handle(Customer|Lead $on, string $note, User $actor): Activity
    {
        return $this->log->handle($on, ActivityType::Note, 'Note', $actor, $note);
    }
}
