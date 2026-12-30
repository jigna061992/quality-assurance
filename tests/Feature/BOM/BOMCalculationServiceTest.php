<?php

namespace Tests\Feature\BOM;

use App\Exceptions\BomStateException;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Services\BOMCalculationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BOMCalculationServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string, 4: string}>
     */
    public static function requirements(): array
    {
        return [
            'no wastage' => ['1', '0.4', '0', '525', '210'],
            '5% wastage' => ['1', '0.4', '5', '525', '220.5'],
            'base quantity above one' => ['100', '40', '0', '525', '210'],
            'repeating decimal is rounded once' => ['3', '1', '0', '300', '100'],
            'smallest quantity' => ['1', '0.000001', '0', '1', '0.000001'],
            'many digits are all kept' => ['1', '12345.678901', '0', '1000', '12345678.901'],
        ];
    }

    #[DataProvider('requirements')]
    public function test_calculates_required_material(string $base, string $quantity, string $wastage, string $planned, string $expected): void
    {
        $bom = Bom::factory()->active()->create(['base_quantity' => $base]);
        BomItem::factory()->for($bom)->create(['quantity' => $quantity, 'wastage_percent' => $wastage]);

        $result = app(BOMCalculationService::class)->calculate($bom->fresh(), $planned);

        $this->assertSame($expected, $result['lines'][0]['required_quantity']);
        $this->assertSame($expected, $result['totals'][0]['required_quantity']);
    }

    public function test_separates_wastage_from_the_net_quantity(): void
    {
        $bom = Bom::factory()->active()->create();
        BomItem::factory()->for($bom)->create(['quantity' => '0.4', 'wastage_percent' => '5']);

        $line = app(BOMCalculationService::class)->calculate($bom->fresh(), '525')['lines'][0];

        $this->assertSame('210', $line['net_quantity']);
        $this->assertSame('10.5', $line['wastage_quantity']);
    }

    public function test_totals_lines_of_one_material_in_its_stock_unit(): void
    {
        $steel = Item::factory()->create(['unit' => 'kg']);
        $bom = Bom::factory()->active()->create();
        BomItem::factory()->for($bom)->for($steel)->create(['quantity' => '0.4', 'unit' => 'kg']);
        BomItem::factory()->for($bom)->for($steel)->create(['quantity' => '50', 'unit' => 'g']);

        $result = app(BOMCalculationService::class)->calculate($bom->fresh(), '10');

        $this->assertSame(['4', '500'], array_column($result['lines'], 'required_quantity'));
        $this->assertSame(['4.5'], array_column($result['totals'], 'required_quantity'));
        $this->assertSame('kg', $result['totals'][0]['unit']);
    }

    public function test_refuses_a_draft_bom(): void
    {
        $this->expectException(BomStateException::class);

        app(BOMCalculationService::class)->calculate(Bom::factory()->create(), '1');
    }
}
