<?php

namespace App\Enums;

enum RoleName: string
{
    case Admin = 'admin';
    case Manager = 'manager';
    case Executive = 'executive';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Manager => 'Sales manager',
            self::Executive => 'Sales executive',
        };
    }

    public function requiresTwoFactor(): bool
    {
        return $this !== self::Executive;
    }

    /** @return list<PermissionName> */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => PermissionName::cases(),
            self::Manager => [PermissionName::ViewTeam, PermissionName::ManagePartners, PermissionName::ImportLeads],
            self::Executive => [],
        };
    }
}
