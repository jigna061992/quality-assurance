<?php

namespace App\Services\WorkOrders;

use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Services\BOMCalculationService;
use App\Support\Decimal;
use Illuminate\Support\Collection;

/**
 * Material needed for a planned quantity, compared with usable stock. All quantities come from the
 * Material Calculator.
 */
class MaterialRequirementService
{
    public function __construct(private BOMCalculationService $calculator) {}

    /**
     * One row per BOM line, ready to be copied to a work order.
     *
     * @return Collection<int, array{line: BomItem, required_quantity: string, stock_quantity: string}>
     */
    public function lines(Bom $bom, string $plannedQuantity): Collection
    {
        $bom->loadMissing(['items.item', 'items.routingStep']);

        return $bom->items->map(function (BomItem $line) use ($bom, $plannedQuantity): array {
            $result = $this->calculator->calculate((clone $bom)->setRelation('items', $bom->items->only([$line->id])), $plannedQuantity);

            return [
                'line' => $line,
                'required_quantity' => $result['lines'][0]['required_quantity'],
                'stock_quantity' => $result['totals'][0]['required_quantity'],
            ];
        });
    }

    /**
     * One row per material, in the unit of the item.
     *
     * @return Collection<int, array{item: Item, required: string, on_hand: string, usable: string, shortage: string, batches: Collection}>
     */
    public function availability(Bom $bom, string $plannedQuantity): Collection
    {
        $totals = collect($this->calculator->calculate($bom, $plannedQuantity)['totals']);
        $items = Item::withStockLevels()
            ->with(['batches' => fn ($query) => $query->usable()->firstExpiryFirst()])
            ->findMany($totals->pluck('item_id'))
            ->keyBy('id');

        return $totals->map(fn (array $total): array => [
            'item' => $items[$total['item_id']],
            'required' => $total['required_quantity'],
            'on_hand' => $items[$total['item_id']]->stock_on_hand,
            'usable' => $items[$total['item_id']]->stock_usable,
            'shortage' => Decimal::trim($items[$total['item_id']]->shortageOf($total['required_quantity'])),
            'batches' => $items[$total['item_id']]->batches,
        ]);
    }

    /**
     * @param  Collection<int, array{shortage: string}>  $availability
     */
    public function isShort(Collection $availability): bool
    {
        return $availability->contains(fn (array $row): bool => bccomp($row['shortage'], '0', 6) > 0);
    }
}
