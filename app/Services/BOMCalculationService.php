<?php

namespace App\Services;

use App\Exceptions\BomStateException;
use App\Models\Bom;
use App\Models\BomItem;
use App\Support\Decimal;
use App\Support\UnitConverter;

class BOMCalculationService
{
    /**
     * Single-level material requirement for a planned quantity, in the BOM's unit:
     * (planned / base) * material quantity * (1 + wastage / 100).
     *
     * Each result is multiplied out first and divided once, so it is rounded only once.
     *
     * @return array{
     *     planned_quantity: string,
     *     unit: string,
     *     lines: list<array{item_id: int, code: string, name: string, process_name: ?string, quantity_per_base: string, wastage_percent: string, net_quantity: string, wastage_quantity: string, required_quantity: string, unit: string}>,
     *     totals: list<array{item_id: int, code: string, name: string, required_quantity: string, unit: string}>
     * }
     *
     * @throws BomStateException
     */
    public function calculate(Bom $bom, string $plannedQuantity): array
    {
        if (! $bom->isActive()) {
            throw new BomStateException($bom, 'Material requirements can only be calculated for an active BOM.');
        }

        $bom->loadMissing(['items.item', 'items.routingStep']);

        $lines = [];
        $totals = [];

        foreach ($bom->items as $line) {
            $required = $this->requiredQuantity($bom, $line, $plannedQuantity);
            $net = Decimal::divide(Decimal::multiply($plannedQuantity, $line->quantity), $bom->base_quantity);
            $item = $line->item;

            $lines[] = [
                'item_id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'process_name' => $line->routingStep?->process_name,
                'quantity_per_base' => Decimal::trim($line->quantity),
                'wastage_percent' => Decimal::trim($line->wastage_percent),
                'net_quantity' => Decimal::trim($net),
                'wastage_quantity' => Decimal::trim(Decimal::subtract($required, $net)),
                'required_quantity' => Decimal::trim($required),
                'unit' => $line->unit,
            ];

            $totals[$item->id] ??= [
                'item_id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'required_quantity' => '0',
                'unit' => $item->unit,
            ];
            $totals[$item->id]['required_quantity'] = Decimal::trim(Decimal::add(
                $totals[$item->id]['required_quantity'],
                $this->requiredQuantity($bom, $line, $plannedQuantity, $item->unit),
            ));
        }

        return [
            'planned_quantity' => Decimal::trim($plannedQuantity),
            'unit' => $bom->unit,
            'lines' => $lines,
            'totals' => array_values($totals),
        ];
    }

    private function requiredQuantity(Bom $bom, BomItem $line, string $plannedQuantity, ?string $targetUnit = null): string
    {
        [$multiplier, $divisor] = UnitConverter::ratio($line->unit, $targetUnit ?? $line->unit);
        $percentWithWastage = Decimal::add('100', $line->wastage_percent);

        return Decimal::divide(
            Decimal::multiply($plannedQuantity, $line->quantity, $percentWithWastage, $multiplier),
            Decimal::multiply($bom->base_quantity, '100', $divisor),
        );
    }
}
