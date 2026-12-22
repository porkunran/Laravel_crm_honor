<?php

namespace App\Enums;

/** What to do with rows that match something the CRM already has. */
enum DuplicateChoice: string
{
    case Skip = 'skip';
    case Add = 'add';
    case Update = 'update';

    public function label(): string
    {
        return match ($this) {
            self::Skip => 'Skip them',
            self::Add => 'Add as new enquiry',
            self::Update => 'Update details',
        };
    }

    /** @return array<string, string> */
    public static function choices(ImportKind $kind): array
    {
        return $kind === ImportKind::Leads
            ? [self::Skip->value => 'Skip them', self::Add->value => 'Add as new enquiry', self::Update->value => 'Update customer details']
            : [self::Skip->value => 'Skip them', self::Update->value => 'Update them'];
    }
}
