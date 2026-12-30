<?php

namespace App\Services\WorkOrders;

use App\Enums\StockEntryType;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\StockEntry;
use App\Models\WorkOrder;
use App\Models\WorkOrderMaterial;
use Illuminate\Support\Collection;

/**
 * Issued, returned and used material of a work order, read from the stock ledger and the lot materials.
 *
 * @phpstan-type BatchBalance array{batch: MaterialBatch, issued: string, returned: string, consumed: string, unused: string}
 * @phpstan-type Balance array{item: Item, required: string, issued: string, returned: string, consumed: string, unused: string, remaining: string, batches: Collection<int, BatchBalance>}
 */
class MaterialBalances
{
    /**
     * Material of a released order: issued, returned and consumed, in the unit of the item.
     * Batches are in the order in which they were issued.
     *
     * @return Collection<int, Balance> Keyed by item id.
     */
    public function of(WorkOrder $order): Collection
    {
        $order->loadMissing('materials.item');
        $entries = $order->stockEntries()->with('batch')->whereIn('type', [StockEntryType::Issued, StockEntryType::Returned])->orderBy('id')->get()->groupBy('item_id');
        $consumed = $order->consumptions()->get()->groupBy('material_batch_id')->map(fn (Collection $rows): string => $this->sum($rows->pluck('quantity')));

        return $order->materials->groupBy('item_id')->map(function (Collection $lines, int $itemId) use ($entries, $consumed): array {
            $batches = $entries->get($itemId, collect())->groupBy('material_batch_id')->map(function (Collection $entries, int $batchId) use ($consumed): array {
                [$issues, $returns] = $entries->partition(fn (StockEntry $entry): bool => $entry->type === StockEntryType::Issued);
                $issued = bcmul($this->sum($issues->pluck('quantity')), '-1', 6);
                $returned = $this->sum($returns->pluck('quantity'));
                $used = $consumed->get($batchId, '0');

                return [
                    'batch' => $entries->first()->batch,
                    'issued' => $issued,
                    'returned' => $returned,
                    'consumed' => $used,
                    'unused' => bcsub(bcsub($issued, $returned, 6), $used, 6),
                ];
            })->values();
            $required = $this->sum($lines->map(fn (WorkOrderMaterial $line): string => $line->stock_quantity));
            [$issued, $returned, $used, $unused] = array_map(fn (string $key): string => $this->sum($batches->pluck($key)), ['issued', 'returned', 'consumed', 'unused']);
            $remaining = bcsub($required, bcsub($issued, $returned, 6), 6);

            return [
                'item' => $lines->first()->item,
                'required' => $required,
                'issued' => $issued,
                'returned' => $returned,
                'consumed' => $used,
                'unused' => $unused,
                'remaining' => $remaining,
                'batches' => $batches,
            ];
        });
    }

    /**
     * @param  iterable<string>  $quantities
     */
    private function sum(iterable $quantities): string
    {
        return collect($quantities)->reduce(fn (string $sum, string $quantity): string => bcadd($sum, $quantity, 6), '0');
    }
}
