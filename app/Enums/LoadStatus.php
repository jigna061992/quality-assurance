<?php

namespace App\Enums;

enum LoadStatus: string
{
    case Normal = 'normal';
    case High = 'high';
    case Over = 'over';

    /**
     * @param  string  $percent  Not rounded, so that 100.01 is over capacity.
     */
    public static function fromPercent(string $percent): self
    {
        return match (true) {
            bccomp($percent, '100', 6) > 0 => self::Over,
            bccomp($percent, '80', 6) >= 0 => self::High,
            default => self::Normal,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Normal => 'Normal',
            self::High => 'High utilisation',
            self::Over => 'Over capacity',
        };
    }
}
