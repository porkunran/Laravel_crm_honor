<?php

namespace App\Events;

use App\Models\Lead;
use App\Models\MasterDataOption;
use App\Models\User;

/** A lead moved to another stage, open or closed. */
final readonly class StageChanged
{
    public function __construct(public Lead $lead, public MasterDataOption $from, public MasterDataOption $to, public ?User $actor) {}
}
