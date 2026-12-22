<?php

namespace App\Enums;

enum ImportKind: string
{
    case Leads = 'leads';
    case Projects = 'projects';

    public function label(): string
    {
        return match ($this) {
            self::Leads => 'Leads',
            self::Projects => 'Projects and units',
        };
    }
}
