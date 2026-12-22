<?php

namespace App\Enums;

enum ImportRowStatus: string
{
    case Ready = 'ready';
    case Error = 'error';
    case Imported = 'imported';
    case Updated = 'updated';
    case Skipped = 'skipped';
    case Failed = 'failed';
    case Undone = 'undone';
    case Kept = 'kept';

    public function label(): string
    {
        return match ($this) {
            self::Ready => 'Ready',
            self::Error => 'Needs fixing',
            self::Imported => 'Imported',
            self::Updated => 'Updated',
            self::Skipped => 'Skipped',
            self::Failed => 'Failed',
            self::Undone => 'Undone',
            self::Kept => 'Kept',
        };
    }
}
