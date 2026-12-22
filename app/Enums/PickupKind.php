<?php

namespace App\Enums;

enum PickupKind: string
{
    case Own = 'own';
    case Cab = 'cab';

    public function label(): string
    {
        return $this === self::Own ? 'Comes on their own' : 'We send a cab';
    }

    /** @return array<string, string> */
    public static function choices(): array
    {
        return array_column(array_map(fn (self $kind) => [$kind->value, $kind->label()], self::cases()), 1, 0);
    }
}
