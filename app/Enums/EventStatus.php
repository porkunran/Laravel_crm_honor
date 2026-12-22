<?php

namespace App\Enums;

enum EventStatus: string
{
    case Received = 'received';
    case Processed = 'processed';
    case Review = 'review';
    case Ignored = 'ignored';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Waiting',
            self::Processed => 'Done',
            self::Review => 'Needs review',
            self::Ignored => 'Ignored',
        };
    }
}
