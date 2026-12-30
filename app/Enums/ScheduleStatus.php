<?php

namespace App\Enums;

enum ScheduleStatus: string
{
    case Scheduled = 'scheduled';
    /** The machine or the calendar changed: the time is no longer valid and does not occupy the machine. */
    case Affected = 'affected';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
