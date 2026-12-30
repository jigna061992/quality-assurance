<?php

namespace App\Services;

use App\Models\Bom;
use App\Models\RoutingStep;
use App\Support\Decimal;

class BOMTimeCalculationService
{
    /**
     * Production time per routing step, in step order:
     * setup + batch time + (run minutes per piece * quantity).
     *
     * The totals add up all steps, as if they run one after another. Batch time counts once
     * per step because the master data has no batch size.
     *
     * @return array{
     *     quantity: string,
     *     steps: list<array{step_number: int, process_name: string, setup_minutes: string, run_minutes: string, batch_minutes: string, total_minutes: string, duration: string}>,
     *     totals: array{setup_minutes: string, run_minutes: string, batch_minutes: string, total_minutes: string, duration: string}
     * }
     */
    public function calculate(Bom $bom, string $quantity): array
    {
        $bom->loadMissing('routingSteps');

        $totals = ['setup_minutes' => '0', 'run_minutes' => '0', 'batch_minutes' => '0'];
        $steps = [];

        foreach ($bom->routingSteps as $step) {
            $times = $this->stepTimes($step, $quantity);

            foreach ($times as $key => $minutes) {
                $totals[$key] = Decimal::add($totals[$key], $minutes);
            }

            $steps[] = [
                'step_number' => $step->step_number,
                'process_name' => $step->process_name,
                ...$this->summarise($times),
            ];
        }

        return [
            'quantity' => Decimal::trim($quantity),
            'steps' => $steps,
            'totals' => $this->summarise($totals),
        ];
    }

    /**
     * @return array{setup_minutes: string, run_minutes: string, batch_minutes: string}
     */
    private function stepTimes(RoutingStep $step, string $quantity): array
    {
        return [
            'setup_minutes' => $step->setup_minutes,
            'run_minutes' => Decimal::multiply($step->run_minutes_per_piece, $quantity),
            'batch_minutes' => $step->batch_minutes,
        ];
    }

    /**
     * @param  array{setup_minutes: string, run_minutes: string, batch_minutes: string}  $times
     * @return array{setup_minutes: string, run_minutes: string, batch_minutes: string, total_minutes: string, duration: string}
     */
    private function summarise(array $times): array
    {
        $times['total_minutes'] = array_reduce($times, Decimal::add(...), '0');
        $times = array_map(fn (string $minutes): string => Decimal::trim(Decimal::divide($minutes, '1')), $times);

        return [...$times, 'duration' => $this->duration($times['total_minutes'])];
    }

    /**
     * Hours and whole minutes, rounded to the nearest minute: "545" becomes "9 h 5 min".
     */
    private function duration(string $minutes): string
    {
        $wholeMinutes = bcadd($minutes, '0.5', 0);

        return bcdiv($wholeMinutes, '60', 0).' h '.bcmod($wholeMinutes, '60', 0).' min';
    }
}
