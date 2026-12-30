<?php

namespace App\Enums;

/**
 * How a line of an inspection plan is checked.
 */
enum ParameterType: string
{
    case Measured = 'measured';
    case YesNo = 'yes_no';

    public function label(): string
    {
        return match ($this) {
            self::Measured => 'Measured',
            self::YesNo => 'Yes / No',
        };
    }
}
