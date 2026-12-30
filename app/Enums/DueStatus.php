<?php

namespace App\Enums;

enum DueStatus: string
{
    case Overdue = 'overdue';
    case ScheduledLate = 'scheduled_late';
    case DueSoon = 'due_soon';

    public function label(): string
    {
        return match ($this) {
            self::Overdue => 'Overdue',
            self::ScheduledLate => 'Will finish late',
            self::DueSoon => 'Due soon',
        };
    }
}
