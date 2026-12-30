<?php

namespace App\Services;

use App\Enums\BomStatus;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Support\Decimal;
use App\Support\UnitConverter;
use Illuminate\Support\Collection;

/**
 * Compares the materials entered on a BOM form with usable stock. It only informs: a BOM is a
 * recipe, so a shortage never prevents saving it.
 */
class BomStockCheckService
{
    public function __construct(private BOMCalculationService $calculator) {}

    /**
     * @param  list<array{item_id: int, quantity?: ?string, unit?: ?string, wastage_percent?: ?string}>  $lines
     * @return Collection<int, array<string, mixed>> Keyed by item id; quantities are in the unit of the item.
     */
    public function check(?string $baseQuantity, ?string $plannedQuantity, array $lines): Collection
    {
        $items = Item::withStockLevels()->findMany(array_column($lines, 'item_id'))->keyBy('id');
        $required = $this->requiredQuantities($baseQuantity, $plannedQuantity, $lines, $items);

        return $items->map(function (Item $item) use ($required): array {
            $quantity = $required[$item->id] ?? null;
            $shortage = $quantity === null ? null : Decimal::trim($item->shortageOf($quantity));
            $status = $item->stockStatus($quantity ?? '0');

            return [
                'item' => $item->label(),
                'unit' => $item->unit,
                'on_hand' => Decimal::trim($item->stock_on_hand),
                'usable' => Decimal::trim($item->stock_usable),
                'pending' => Decimal::trim($item->stock_pending),
                'expired' => Decimal::trim($item->stock_expired),
                'blocked' => Decimal::trim($item->stock_blocked),
                'minimum' => Decimal::trim($item->minimum_stock),
                'required' => $quantity,
                'shortage' => $shortage,
                'status' => $status->value,
                'status_label' => $status->label(),
                'message' => $shortage !== null && $shortage !== '0' ? "Insufficient Material Stock: {$shortage} {$item->unit} required." : null,
            ];
        });
    }

    /**
     * Uses the Material Calculator on an unsaved BOM, so both always agree.
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  Collection<int, Item>  $items
     * @return array<int, string>
     */
    private function requiredQuantities(?string $baseQuantity, ?string $plannedQuantity, array $lines, Collection $items): array
    {
        if ($baseQuantity === null) {
            return [];
        }

        $bomItems = collect($lines)
            ->filter(fn (array $line): bool => isset($line['quantity'], $line['unit'], $items[$line['item_id']])
                && UnitConverter::areCompatible($line['unit'], $items[$line['item_id']]->unit))
            ->map(fn (array $line): BomItem => (new BomItem([
                'item_id' => $line['item_id'],
                'quantity' => $line['quantity'],
                'unit' => $line['unit'],
                'wastage_percent' => $line['wastage_percent'] ?? '0',
            ]))->setRelation('item', $items[$line['item_id']])->setRelation('routingStep', null));

        $bom = new Bom(['base_quantity' => $baseQuantity, 'unit' => 'piece']);
        $bom->status = BomStatus::Active;
        $bom->setRelation('items', (new BomItem)->newCollection($bomItems->values()->all()));

        return array_column($this->calculator->calculate($bom, $plannedQuantity ?? $baseQuantity)['totals'], 'required_quantity', 'item_id');
    }
}
