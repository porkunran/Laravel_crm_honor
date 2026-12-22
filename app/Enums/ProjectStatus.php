<?php

namespace App\Enums;

enum ProjectStatus: string
{
    case PreLaunch = 'pre_launch';
    case Selling = 'selling';
    case SoldOut = 'sold_out';
    case Handover = 'handover';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::PreLaunch => 'Pre-launch',
            self::Selling => 'Selling',
            self::SoldOut => 'Sold out',
            self::Handover => 'Handover',
            self::Closed => 'Closed',
        };
    }

    public function takesEnquiries(): bool
    {
        return $this === self::PreLaunch || $this === self::Selling;
    }

    /**
     * "Sold out" is set by the CRM once units exist, so people never pick it.
     *
     * @return array<string, string>
     */
    public static function choices(): array
    {
        return collect(self::cases())->reject(fn (self $status) => $status === self::SoldOut)
            ->mapWithKeys(fn (self $status) => [$status->value => $status->label()])->all();
    }
}
