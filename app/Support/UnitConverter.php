<?php

namespace App\Support;

use InvalidArgumentException;

final class UnitConverter
{
    /**
     * The units that the current industry works with.
     *
     * @return list<string>
     */
    public static function units(): array
    {
        return app(CurrentIndustry::class)->template()?->setting('units') ?? array_keys(config('units'));
    }

    /**
     * Units that are counted, so that a fraction makes no sense.
     */
    public static function isCounted(string $unit): bool
    {
        return config("units.{$unit}.dimension") === 'count' || config("units.{$unit}.is_counted", false);
    }

    public static function isWhole(string $quantity): bool
    {
        return bccomp($quantity, bcadd($quantity, '0', 0), Decimal::QUANTITY_SCALE) === 0;
    }

    public static function areCompatible(string $from, string $to): bool
    {
        $dimension = config("units.{$from}.dimension");

        return $from === $to || ($dimension !== null && $dimension === config("units.{$to}.dimension"));
    }

    /**
     * Factors that convert a quantity: quantity * first / second.
     *
     * @return array{0: string, 1: string}
     */
    public static function ratio(string $from, string $to): array
    {
        if ($from === $to) {
            return ['1', '1'];
        }

        if (! self::areCompatible($from, $to)) {
            throw new InvalidArgumentException("No unit conversion is configured from {$from} to {$to}.");
        }

        return [config("units.{$from}.factor"), config("units.{$to}.factor")];
    }
}
