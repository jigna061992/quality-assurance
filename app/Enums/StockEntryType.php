<?php

namespace App\Enums;

enum StockEntryType: string
{
    case Received = 'received';
    case Issued = 'issued';
    case Returned = 'returned';
    case Adjusted = 'adjusted';
    case StatusChanged = 'status_changed';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Stock received',
            self::Issued => 'Stock issued',
            self::Returned => 'Stock returned',
            self::Adjusted => 'Stock adjusted',
            self::StatusChanged => 'Status changed',
        };
    }
}
