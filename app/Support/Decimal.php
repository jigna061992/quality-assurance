<?php

namespace App\Support;

/**
 * Exact decimal arithmetic on numeric strings (BCMath); no binary floating point.
 */
final class Decimal
{
    public const QUANTITY_SCALE = 6;

    /** Enough digits to hold every intermediate product of quantities, percentages and unit factors exactly. */
    private const WORKING_SCALE = 30;

    public static function multiply(string ...$factors): string
    {
        return array_reduce(
            $factors,
            fn (string $product, string $factor): string => bcmul($product, $factor, self::WORKING_SCALE),
            '1',
        );
    }

    public static function add(string $left, string $right): string
    {
        return bcadd($left, $right, self::WORKING_SCALE);
    }

    public static function subtract(string $left, string $right): string
    {
        return bcsub($left, $right, self::WORKING_SCALE);
    }

    /**
     * Divide two non-negative numbers, rounding half up to the quantity scale.
     */
    public static function divide(string $numerator, string $denominator): string
    {
        $truncated = bcdiv($numerator, $denominator, self::QUANTITY_SCALE + 1);
        $half = '0.'.str_repeat('0', self::QUANTITY_SCALE).'5';

        return bcadd($truncated, $half, self::QUANTITY_SCALE);
    }

    /**
     * Drop insignificant trailing zeros: "210.500000" becomes "210.5".
     */
    public static function trim(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
