<?php

namespace Tests\Feature\BOM;

use App\Models\Bom;
use App\Models\RoutingStep;
use App\Services\BOMTimeCalculationService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class BOMTimeCalculationServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[TestWith(['45', '1', '0', '500', '545', '9 h 5 min'], 'laser cutting example')]
    #[TestWith(['30', '0', '20', '500', '50', '0 h 50 min'], 'batch process')]
    #[TestWith(['30', '0.1', '20', '5', '50.5', '0 h 51 min'], 'batch with run time')]
    #[TestWith(['0', '0.4', '0', '149', '59.6', '1 h 0 min'], 'rounding reaches a full hour')]
    public function test_calculates_step_time(string $setup, string $run, string $batch, string $quantity, string $total, string $duration): void
    {
        $step = RoutingStep::factory()->create(['setup_minutes' => $setup, 'run_minutes_per_piece' => $run, 'batch_minutes' => $batch]);

        $result = app(BOMTimeCalculationService::class)->calculate($step->bom, $quantity);

        $this->assertSame($total, $result['steps'][0]['total_minutes']);
        $this->assertSame($duration, $result['steps'][0]['duration']);
    }

    public function test_lists_steps_in_sequence_and_totals_each_kind_of_time(): void
    {
        $bom = Bom::factory()->create();
        RoutingStep::factory()->for($bom)->create(['step_number' => 20, 'process_name' => 'Curing', 'setup_minutes' => '30', 'run_minutes_per_piece' => '0', 'batch_minutes' => '20']);
        RoutingStep::factory()->for($bom)->create(['step_number' => 10, 'process_name' => 'Laser Cutting', 'setup_minutes' => '45', 'run_minutes_per_piece' => '1']);

        $result = app(BOMTimeCalculationService::class)->calculate($bom, '500');

        $this->assertSame(['Laser Cutting', 'Curing'], array_column($result['steps'], 'process_name'));
        $this->assertSame(['setup_minutes' => '75', 'run_minutes' => '500', 'batch_minutes' => '20', 'total_minutes' => '595', 'duration' => '9 h 55 min'], $result['totals']);
    }
}
