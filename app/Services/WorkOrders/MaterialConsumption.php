<?php

namespace App\Services\WorkOrders;

use App\Models\WorkOrder;
use App\Models\WorkOrderMaterial;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use App\Support\UnitConverter;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Decides which issued batches the pieces of a work order used up: always the batch that was issued
 * first. Used by ProductionEntryService for one entry, while the work order is locked.
 *
 * @phpstan-type Used list<array{item_id: int, material_batch_id: int, quantity: string}>
 */
final class MaterialConsumption
{
    /** Rounding differences below this quantity never start another batch. */
    private const TOLERANCE = '0.00001';

    /** @var array<int, list<array{batch_id: int, unused: string}>> Item id => issued batches, oldest issue first */
    private array $queues = [];

    /** @var array<int, string> Item id => quantity used so far */
    private array $consumed = [];

    /** @var array<int, string> Material line id => pieces that used it so far */
    private array $pieces = [];

    /** @var Collection<int, Collection<int, WorkOrderMaterial>> Material lines by item id */
    private Collection $lines;

    /** Smallest part of the product that is made: one piece, or a fraction for weight and volume. */
    private string $unit;

    /**
     * @param  Collection<int, array<string, mixed>>  $balances  From MaterialBalances::of().
     */
    public function __construct(private WorkOrder $order, Collection $balances, ProductionFlow $flow)
    {
        $this->lines = $order->materials->groupBy('item_id');
        $this->unit = UnitConverter::isCounted($order->unit) ? '1' : '0.000001';

        foreach ($balances as $itemId => $balance) {
            $this->consumed[$itemId] = $balance['consumed'];
            $this->queues[$itemId] = $balance['batches']
                ->filter(fn (array $row): bool => bccomp($row['unused'], '0', 6) > 0)
                ->map(fn (array $row): array => ['batch_id' => $row['batch']->id, 'unused' => $row['unused']])
                ->values()->all();
        }

        foreach ($order->materials as $line) {
            $this->pieces[$line->id] = $flow->piecesConsuming($line->step_number);
        }
    }

    /**
     * Split finished pieces wherever a raw material batch runs out.
     *
     * @return list<array{quantity: string, batch_key: string, used: Used}>
     *
     * @throws ValidationException
     */
    public function finish(string $quantity): array
    {
        $chunks = [];

        while (bccomp($quantity, '0', 6) > 0) {
            // A piece that needs the rest of one batch and the start of the next counts to the next.
            $part = $this->piecesFromCurrentBatches($quantity);
            $part = bccomp($part, $quantity, 6) > 0 ? $quantity : $part;
            $used = [];
            $key = [];

            foreach ($this->lines as $itemId => $lines) {
                $current = $this->queues[$itemId][0]['batch_id'] ?? 0;
                $taken = $this->take($itemId, $this->needed($itemId, $lines, $part));
                $key[] = $taken === [] ? $current : end($taken)['material_batch_id'];
                array_push($used, ...$taken);
            }

            foreach (array_keys($this->pieces) as $lineId) {
                $this->pieces[$lineId] = bcadd($this->pieces[$lineId], $part, 6);
            }

            $quantity = bcsub($quantity, $part, 6);
            $key = md5(implode(',', $key));
            $previous = array_key_last($chunks);

            if ($previous !== null && $chunks[$previous]['batch_key'] === $key) {
                $chunks[$previous]['quantity'] = bcadd($chunks[$previous]['quantity'], $part, 6);
                array_push($chunks[$previous]['used'], ...$used);
            } else {
                $chunks[] = ['quantity' => $part, 'batch_key' => $key, 'used' => $used];
            }
        }

        return array_map(fn (array $chunk): array => [...$chunk, 'used' => $this->merge($chunk['used'])], $chunks);
    }

    /**
     * Material lost with pieces rejected at a step: everything used at that step or before.
     *
     * @return Used
     *
     * @throws ValidationException
     */
    public function reject(string $quantity, int $stepNumber): array
    {
        $used = [];

        foreach ($this->lines as $itemId => $lines) {
            $lost = $lines->filter(fn (WorkOrderMaterial $line): bool => (int) $line->step_number <= $stepNumber);

            if ($lost->isEmpty()) {
                continue;
            }

            array_push($used, ...$this->take($itemId, $this->needed($itemId, $lines, $quantity, $lost->modelKeys())));

            foreach ($lost as $line) {
                $this->pieces[$line->id] = bcadd($this->pieces[$line->id], $quantity, 6);
            }
        }

        return $used;
    }

    /**
     * How many pieces every material can supply without changing its batch.
     */
    private function piecesFromCurrentBatches(string $quantity): string
    {
        $scale = $this->unit === '1' ? 0 : 6;

        foreach ($this->lines as $itemId => $lines) {
            $perPlan = $lines->reduce(fn (string $sum, WorkOrderMaterial $line): string => bcadd($sum, $line->stock_quantity, 6), '0');

            if (bccomp($perPlan, '0', 6) === 0) {
                continue;
            }

            $supported = bcdiv(bcmul($this->queues[$itemId][0]['unused'] ?? '0', $this->order->planned_quantity, 12), $perPlan, $scale);
            $quantity = bccomp($supported, $quantity, 6) < 0 ? $supported : $quantity;
        }

        return bccomp($quantity, $this->unit, 6) < 0 ? $this->unit : $quantity;
    }

    /**
     * Requirement up to and including the new pieces, less what was used already. Counting from the
     * start keeps rounding differences from adding up.
     *
     * @param  Collection<int, WorkOrderMaterial>  $lines
     * @param  list<int>|null  $affected  Lines the new pieces use; null for all.
     */
    private function needed(int $itemId, Collection $lines, string $quantity, ?array $affected = null): string
    {
        $total = $lines->reduce(function (string $sum, WorkOrderMaterial $line) use ($quantity, $affected): string {
            $pieces = $affected === null || in_array($line->id, $affected, true) ? bcadd($this->pieces[$line->id], $quantity, 6) : $this->pieces[$line->id];

            return bcadd($sum, Decimal::divide(Decimal::multiply($line->stock_quantity, $pieces), $this->order->planned_quantity), 6);
        }, '0');

        return bcsub($total, $this->consumed[$itemId], 6);
    }

    /**
     * @return Used
     *
     * @throws ValidationException
     */
    private function take(int $itemId, string $quantity): array
    {
        $used = [];

        while (bccomp($quantity, '0', 6) > 0 && ($used === [] || bccomp($quantity, self::TOLERANCE, 6) > 0)) {
            if (($this->queues[$itemId] ?? []) === []) {
                $item = $this->lines[$itemId]->first()->item;

                throw ValidationException::withMessages(['accepted_quantity' => 'Not enough material is issued: '.Decimal::trim($quantity)." {$item->unit} more of {$item->label()} is needed for these pieces."]);
            }

            $head = &$this->queues[$itemId][0];
            $taken = bccomp($quantity, $head['unused'], 6) > 0 ? $head['unused'] : $quantity;
            $used[] = ['item_id' => $itemId, 'material_batch_id' => $head['batch_id'], 'quantity' => $taken];
            $head['unused'] = bcsub($head['unused'], $taken, 6);
            $isEmpty = bccomp($head['unused'], '0', 6) === 0;
            unset($head);

            if ($isEmpty) {
                array_shift($this->queues[$itemId]);
            }

            $this->consumed[$itemId] = bcadd($this->consumed[$itemId], $taken, 6);
            $quantity = bcsub($quantity, $taken, 6);
        }

        return $used;
    }

    /**
     * @param  Used  $used
     * @return Used
     */
    private function merge(array $used): array
    {
        return collect($used)->groupBy('material_batch_id')->map(fn (Collection $rows): array => [
            ...$rows->first(),
            'quantity' => $rows->reduce(fn (string $sum, array $row): string => bcadd($sum, $row['quantity'], 6), '0'),
        ])->values()->all();
    }
}
