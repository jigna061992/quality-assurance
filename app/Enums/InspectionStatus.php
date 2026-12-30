<?php

namespace App\Enums;

enum InspectionStatus: string
{
    case Completed = 'completed';
    case AwaitingApproval = 'awaiting_approval';
    case Refused = 'refused';
    case Corrected = 'corrected';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::AwaitingApproval => 'Waiting for approval',
            self::Refused => 'Not approved',
            self::Corrected => 'Corrected',
        };
    }
}
