<?php

namespace App\Enums;

enum MachineAvailability: string
{
    case Available = 'available';
    case Maintenance = 'maintenance';
    case Unavailable = 'unavailable';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
