<?php

namespace Tests\Unit\Support;

use App\Support\Decimal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class DecimalTest extends TestCase
{
    #[TestWith(['1', '3', '0.333333'], 'rounds down')]
    #[TestWith(['2', '3', '0.666667'], 'rounds up')]
    #[TestWith(['1', '2000000', '0.000001'], 'rounds half up')]
    #[TestWith(['630', '3', '210.000000'], 'exact')]
    public function test_divides_with_a_single_half_up_rounding(string $numerator, string $denominator, string $expected): void
    {
        $this->assertSame($expected, Decimal::divide($numerator, $denominator));
    }

    #[TestWith(['210.500000', '210.5'])]
    #[TestWith(['210.000000', '210'])]
    #[TestWith(['100', '100'])]
    #[TestWith(['0.000000', '0'])]
    public function test_trims_only_insignificant_zeros(string $value, string $expected): void
    {
        $this->assertSame($expected, Decimal::trim($value));
    }

    public function test_multiplies_without_binary_floating_point_error(): void
    {
        $this->assertSame('0.03', Decimal::trim(Decimal::multiply('0.1', '0.3')));
    }
}
