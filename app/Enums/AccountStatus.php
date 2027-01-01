<?php

namespace App\Enums;

/**
 * Whether an account may be used. Only an active account opens the application.
 */
enum AccountStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Not activated',
            self::Active => 'Active',
            self::Inactive => 'Deactivated',
        };
    }
}
