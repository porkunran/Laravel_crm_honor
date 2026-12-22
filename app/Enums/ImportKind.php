<?php

namespace App\Enums;

enum ImportKind: string
{
    case Leads = 'leads';
    case History = 'history';
    case Projects = 'projects';

    public function label(): string
    {
        return match ($this) {
            self::Leads => 'Leads',
            self::History => 'Existing leads (history)',
            self::Projects => 'Projects and units',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Leads => 'A list of people to call. They start as New, dated today.',
            self::History => 'Leads from your old CRM, with their own dates, stage, owner and notes. No timers and no alerts.',
            self::Projects => 'Projects, unit types and units.',
        };
    }

    /** Its rows become leads. */
    public function isLeads(): bool
    {
        return $this !== self::Projects;
    }
}
