<?php

namespace App\Enums;

/** Grouping label only: one executive works a lead from start to finish. */
enum StagePhase: string
{
    case Telecalling = 'telecalling';
    case Sales = 'sales';
    case Closed = 'closed';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
