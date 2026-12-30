<?php

namespace App\Enums;

/**
 * Where a finished lot with pending pieces stands.
 */
enum LotInspectionStatus: string
{
    case Pending = 'pending';
    case InspectAgain = 'inspect_again';
    case AwaitingApproval = 'awaiting_approval';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::InspectAgain => 'Inspect again',
            self::AwaitingApproval => 'Waiting for approval',
        };
    }
}
