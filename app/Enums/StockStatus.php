<?php

namespace App\Enums;

enum StockStatus: string
{
    case Sufficient = 'sufficient';
    case Low = 'low';
    case None = 'no_stock';
    case Expired = 'expired';
    case QualityHold = 'quality_hold';

    public function label(): string
    {
        return match ($this) {
            self::Sufficient => 'Sufficient Stock',
            self::Low => 'Low Stock',
            self::None => 'No Stock',
            self::Expired => 'Expired Stock',
            self::QualityHold => 'Quality Hold',
        };
    }
}
