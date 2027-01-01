<?php

namespace App\Services\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\MaterialStockService;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues material to a work order and takes it back. Stock itself is changed by MaterialStockService.
 */
class WorkOrderMaterialService
{
    public function __construct(private MaterialStockService $stock, private MaterialBalances $balances, private WorkOrderService $workOrders) {}

    /**
     * Issue one material, from one or more batches.
     *
     * @param  array<int, string>  $quantities  Batch id => quantity.
     * @param  array{submission_key: string, entry_date: string, notes?: ?string}  $movement
     *
     * @throws ValidationException
     */
    public function issue(WorkOrder $order, Item $item, array $quantities, array $movement, User $user): void
    {
        DB::transaction(function () use ($order, $item, $quantities, $movement, $user): void {
            $order = $this->workOrders->lock($order);
            $balance = $this->balances->of($order)->get($item->id);

            if (! $order->isOpenForProduction() || $balance === null) {
                $this->fail('quantities', $balance === null ? 'This work order does not need the material.' : "Material cannot be issued while the work order is {$order->status->label()}.");
            }

            // The key decides first, so that a repeated submit is reported as such.
            $this->stock->ensureNotRecorded($item, $movement['submission_key']);
            $total = $this->sum($quantities);

            if (bccomp($total, $balance['remaining'], 6) > 0) {
                $this->fail('quantities', 'Only '.Decimal::trim($balance['remaining'])." {$item->unit} remain to be issued.");
            }

            $this->stock->issueBatches($item, $quantities, $this->forOrder($order, $movement), $user);
            $this->workOrders->start($order, 'Material issued.', $user);
        });
    }

    /**
     * Issue one quantity from the usable batches, first expiry first out.
     *
     * @param  array{submission_key: string, entry_date: string, notes?: ?string, requested_quantity?: ?string}  $movement
     *
     * @throws ValidationException Always for the field issued_quantity, submission_key or entry_date.
     */
    public function issueFirstExpiryFirst(WorkOrder $order, Item $item, string $quantity, array $movement, User $user): void
    {
        DB::transaction(function () use ($order, $item, $quantity, $movement, $user): void {
            // The same order of locks as issue(): first the work order, then the material.
            $order = $this->workOrders->lock($order);
            $this->stock->ensureNotRecorded($item, $movement['submission_key']);
            $batches = $item->batches()->usable()->firstExpiryFirst()->lockForUpdate()->get();
            $available = $this->sum($batches->pluck('available_quantity'));

            if (bccomp($quantity, $available, 6) > 0) {
                $this->fail('issued_quantity', 'Only '.Decimal::trim($available)." {$item->unit} of {$item->label()} is available.");
            }

            $quantities = [];

            foreach ($batches as $batch) {
                if (bccomp($quantity, '0', 6) > 0) {
                    $quantities[$batch->id] = bccomp($quantity, $batch->available_quantity, 6) > 0 ? $batch->available_quantity : $quantity;
                    $quantity = bcsub($quantity, $quantities[$batch->id], 6);
                }
            }

            try {
                $this->issue($order, $item, $quantities, $movement, $user);
            } catch (ValidationException $exception) {
                $errors = $exception->errors();

                throw isset($errors['quantities']) ? ValidationException::withMessages(['issued_quantity' => $errors['quantities']]) : $exception;
            }
        });
    }

    /**
     * Take unused material back into the batch it came from.
     *
     * @param  array{submission_key: string, entry_date: string, notes?: ?string}  $movement
     *
     * @throws ValidationException
     */
    public function returnUnused(WorkOrder $order, MaterialBatch $batch, string $quantity, array $movement, User $user): void
    {
        DB::transaction(function () use ($order, $batch, $quantity, $movement, $user): void {
            $order = $this->workOrders->lock($order);

            if (! in_array($order->status, WorkOrderStatus::OPEN_FOR_RETURNS, true)) {
                $this->fail('quantity', "Material cannot be returned while the work order is {$order->status->label()}.");
            }

            $this->stock->ensureNotRecorded($batch->item, $movement['submission_key']);
            $unused = $this->balances->of($order)->get($batch->item_id)['batches'] ?? collect();
            $unused = $unused->first(fn (array $row): bool => $row['batch']->is($batch))['unused'] ?? '0';

            if (bccomp($quantity, $unused, 6) > 0) {
                $this->fail('quantity', 'Only '.Decimal::trim($unused)." {$batch->item->unit} of batch {$batch->batch_number} is unused.");
            }

            $this->stock->returnToBatch($batch, $quantity, $this->forOrder($order, $movement), $user);
        });
    }

    /**
     * @param  array<string, mixed>  $movement
     * @return array<string, mixed>
     */
    private function forOrder(WorkOrder $order, array $movement): array
    {
        return [...$movement, 'reference' => $order->number(), 'work_order_id' => $order->id];
    }

    /**
     * @param  iterable<string>  $quantities
     */
    private function sum(iterable $quantities): string
    {
        return collect($quantities)->reduce(fn (string $sum, string $quantity): string => bcadd($sum, $quantity, 6), '0');
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
