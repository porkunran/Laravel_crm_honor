<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Mapping = 'mapping';
    case Preview = 'preview';
    case Running = 'running';
    case Done = 'done';
    case Failed = 'failed';
    case Undone = 'undone';

    public function label(): string
    {
        return match ($this) {
            self::Mapping => 'Match columns',
            self::Preview => 'Check and preview',
            self::Running => 'Importing',
            self::Done => 'Imported',
            self::Failed => 'Stopped',
            self::Undone => 'Undone',
        };
    }

    public function colour(): BadgeColour
    {
        return match ($this) {
            self::Done => BadgeColour::Success,
            self::Running => BadgeColour::Brand,
            self::Failed => BadgeColour::Danger,
            self::Undone => BadgeColour::Neutral,
            default => BadgeColour::Warning,
        };
    }
}
