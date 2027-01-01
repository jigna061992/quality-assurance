<?php

namespace App\Services;

use App\Enums\BatchStatus;
use App\Enums\MaterialRequestStatus;
use App\Enums\StockEntryType;
use App\Models\AuditLog;
use App\Models\Item;
use App\Models\MaterialBatch;
use App\Models\MaterialRequest;
use App\Models\StockEntry;
use App\Models\User;
use App\Support\Decimal;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes stock. Each change locks the item, so that changes to the same
 * material wait for each other, and saves the batch and its stock entry together or not at all.
 * Batches are read with a lock too: a plain read could still show the quantity from before the wait.
 *
 * @phpstan-type Movement array{submission_key: string, entry_date: string, reference?: ?string, notes?: ?string, work_order_id?: ?int, inspection_id?: ?int, requested_quantity?: ?string}
 */
class MaterialStockService
{
    /**
     * @param  array<string, mixed>  $data  Validated by StoreReceiptRequest.
     *
     * @throws ValidationException
     */
    public function receive(Item $item, array $data, User $user): MaterialBatch
    {
        $movement = [
            'submission_key' => $data['submission_key'],
            'entry_date' => $data['received_date'],
            'reference' => $data['purchase_reference'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        try {
            return $this->change($item, $movement, function () use ($item, $data, $movement, $user): MaterialBatch {
                $this->ensureActive($item, 'item_id');
                $batch = new MaterialBatch([
                    ...Arr::only($data, ['material_request_id', 'batch_number', 'received_date', 'expiry_date', 'supplier_name', 'purchase_reference']),
                    'item_id' => $item->id,
                    'created_by' => $user->id,
                ]);
                $batch->forceFill([
                    'received_quantity' => $data['received_quantity'],
                    'available_quantity' => '0',
                    'quality_status' => $data['quality_status'],
                ]);
                $this->record($batch, StockEntryType::Received, $data['received_quantity'], $movement, $user);
                $this->updateRequest($batch, $user);

                return $batch;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['batch_number' => 'This batch number already exists for the material.']);
        }
    }

    /**
     * Issue to production, from one batch or from all usable batches in first-expiry-first-out order.
     *
     * @param  Movement  $movement
     * @return Collection<int, StockEntry>
     *
     * @throws ValidationException
     */
    public function issue(Item $item, string $quantity, ?int $batchId, array $movement, User $user): Collection
    {
        return $this->change($item, $movement, function () use ($item, $quantity, $batchId, $movement, $user): Collection {
            $this->ensureActive($item, 'quantity');
            $batches = $batchId === null
                ? $item->batches()->with('item')->usable()->firstExpiryFirst()->lockForUpdate()->get()
                : $item->batches()->with('item')->whereKey($batchId)->lockForUpdate()->get();

            if ($batchId !== null) {
                $this->ensureIssuable($batches->first());
            }

            $available = $batches->reduce(fn (string $sum, MaterialBatch $batch): string => bcadd($sum, $batch->available_quantity, 6), '0');

            if (bccomp($quantity, $available, 6) > 0) {
                $this->fail('quantity', sprintf('Only %s %s can be issued. Shortage: %s %s.', Decimal::trim($available), $item->unit, Decimal::trim(bcsub($quantity, $available, 6)), $item->unit));
            }

            $entries = new Collection;
            $remaining = $quantity;

            foreach ($batches as $batch) {
                if (bccomp($remaining, '0', 6) <= 0) {
                    break;
                }

                if ($movement['entry_date'] < $batch->received_date->format('Y-m-d')) {
                    $this->fail('entry_date', "Batch {$batch->batch_number} was received on {$batch->received_date->format('d M Y')}, after this date.");
                }

                $taken = bccomp($remaining, $batch->available_quantity, 6) > 0 ? $batch->available_quantity : $remaining;
                $entries->push($this->record($batch, StockEntryType::Issued, bcmul($taken, '-1', 6), $movement, $user));
                $remaining = bcsub($remaining, $taken, 6);
            }

            return $entries;
        });
    }

    /**
     * Issue exact quantities from chosen batches in one transaction.
     *
     * @param  array<int, string>  $quantities  Batch id => quantity.
     * @param  Movement  $movement
     *
     * @throws ValidationException
     */
    public function issueBatches(Item $item, array $quantities, array $movement, User $user): void
    {
        $this->change($item, $movement, function () use ($item, $quantities, $movement, $user): void {
            $this->ensureActive($item, 'quantities');
            $batches = $item->batches()->with('item')->lockForUpdate()->findMany(array_keys($quantities))->keyBy('id');

            foreach ($quantities as $batchId => $quantity) {
                $batch = $batches->get($batchId);
                $this->ensureIssuable($batch);

                if ($movement['entry_date'] < $batch->received_date->format('Y-m-d')) {
                    $this->fail('entry_date', "Batch {$batch->batch_number} was received on {$batch->received_date->format('d M Y')}, after this date.");
                }

                $this->record($batch, StockEntryType::Issued, bcmul($quantity, '-1', 6), $movement, $user);
            }
        });
    }

    /**
     * Accepted production enters stock as a batch with the number of its finished lot. Pieces
     * accepted after rework are added to the same batch.
     *
     * @param  Movement  $movement
     *
     * @throws ValidationException
     */
    public function receiveFinishedGoods(Item $product, string $batchNumber, string $quantity, array $movement, User $user): StockEntry
    {
        return $this->change($product, $movement, function () use ($product, $batchNumber, $quantity, $movement, $user): StockEntry {
            $batch = $product->batches()->where('batch_number', $batchNumber)->lockForUpdate()->first();

            if ($batch === null) {
                $batch = new MaterialBatch(['item_id' => $product->id, 'batch_number' => $batchNumber, 'received_date' => $movement['entry_date'], 'created_by' => $user->id]);
                $batch->forceFill(['received_quantity' => '0', 'available_quantity' => '0', 'quality_status' => BatchStatus::Accepted]);
            }

            $batch->forceFill(['received_quantity' => bcadd($batch->received_quantity, $quantity, 6)]);

            return $this->record($batch, StockEntryType::Received, $quantity, $movement, $user);
        });
    }

    /**
     * @throws ValidationException
     */
    public function ensureNotRecorded(Item $item, string $submissionKey): void
    {
        $this->change($item, ['submission_key' => $submissionKey, 'entry_date' => today()->toDateString()], fn (): null => null);
    }

    /**
     * Unused material comes back into the batch it was issued from.
     *
     * @param  Movement  $movement
     *
     * @throws ValidationException
     */
    public function returnToBatch(MaterialBatch $batch, string $quantity, array $movement, User $user): StockEntry
    {
        return $this->changeBatch($batch, $movement, function (MaterialBatch $batch) use ($quantity, $movement, $user): StockEntry {
            $outstanding = $this->returnableQuantity($batch, $movement['work_order_id'] ?? null);

            if (bccomp($quantity, $outstanding, 6) > 0) {
                $this->fail('quantity', 'Only '.Decimal::trim($outstanding).' '.$batch->item->unit.' of this batch is still issued.');
            }

            return $this->record($batch, StockEntryType::Returned, $quantity, $movement, $user);
        });
    }

    /**
     * Correct a batch after a stock count. The reason is stored in the notes.
     *
     * @param  string  $change  Signed quantity.
     * @param  Movement  $movement
     *
     * @throws ValidationException
     */
    public function adjust(MaterialBatch $batch, string $change, array $movement, User $user): StockEntry
    {
        return $this->changeBatch($batch, $movement, function (MaterialBatch $batch) use ($change, $movement, $user): StockEntry {
            $this->ensureActive($batch->item, 'quantity');

            return $this->record($batch, StockEntryType::Adjusted, $change, $movement, $user);
        });
    }

    /**
     * @param  Movement  $movement
     *
     * @throws ValidationException
     */
    public function changeStatus(MaterialBatch $batch, BatchStatus $status, array $movement, User $user): StockEntry
    {
        return $this->changeBatch($batch, $movement, function (MaterialBatch $batch) use ($status, $movement, $user): StockEntry {
            if (! in_array($status, $batch->quality_status->changeableBy($user), true)) {
                $this->fail('quality_status', "You cannot change this batch from {$batch->quality_status->label()} to {$status->label()}.");
            }

            if ($status === BatchStatus::Accepted && $batch->isPastExpiry()) {
                $this->fail('quality_status', "This batch expired on {$batch->expiry_date->format('d M Y')} and cannot be accepted.");
            }

            $change = "{$batch->quality_status->label()} to {$status->label()}.";
            $batch->forceFill(['quality_status' => $status]);

            return $this->record($batch, StockEntryType::StatusChanged, '0', [...$movement, 'notes' => trim("{$change} ".($movement['notes'] ?? ''))], $user);
        });
    }

    /**
     * Quantity issued from the batch and not returned.
     */
    public function issuedQuantity(MaterialBatch $batch): string
    {
        return $this->outstanding($batch->entries());
    }

    /**
     * The part of it issued to one work order, or issued without a work order. Work orders take
     * their material back themselves, because they know what production used.
     */
    public function returnableQuantity(MaterialBatch $batch, ?int $workOrderId = null): string
    {
        return $this->outstanding($batch->entries()->where('work_order_id', $workOrderId));
    }

    /**
     * @param  HasMany<StockEntry, MaterialBatch>  $entries
     */
    private function outstanding(HasMany $entries): string
    {
        return $entries->whereIn('type', [StockEntryType::Issued, StockEntryType::Returned])->get()
            ->reduce(fn (string $sum, StockEntry $entry): string => bcsub($sum, $entry->quantity, 6), '0');
    }

    /**
     * @template TResult
     *
     * @param  Movement  $movement
     * @param  Closure(MaterialBatch): TResult  $callback
     * @return TResult
     */
    private function changeBatch(MaterialBatch $batch, array $movement, Closure $callback): mixed
    {
        // Read the batch again after the lock: it may have changed since the page was opened.
        return $this->change($batch->item, $movement, function () use ($batch, $movement, $callback): mixed {
            $batch = MaterialBatch::with('item')->lockForUpdate()->findOrFail($batch->id);

            if ($movement['entry_date'] < $batch->received_date->format('Y-m-d')) {
                $this->fail('entry_date', 'The date cannot be before the batch was received.');
            }

            return $callback($batch);
        });
    }

    /**
     * @template TResult
     *
     * @param  Movement  $movement
     * @param  Closure(): TResult  $callback
     * @return TResult
     */
    private function change(Item $item, array $movement, Closure $callback): mixed
    {
        return DB::transaction(function () use ($item, $movement, $callback): mixed {
            Item::whereKey($item->id)->lockForUpdate()->firstOrFail();

            if (StockEntry::where('submission_key', $movement['submission_key'])->exists()) {
                $this->fail('submission_key', 'This transaction was already recorded. Open the form again to enter another one.');
            }

            return $callback();
        });
    }

    /**
     * @param  Movement  $movement
     */
    private function record(MaterialBatch $batch, StockEntryType $type, string $quantity, array $movement, User $user): StockEntry
    {
        $balance = bcadd((string) $batch->available_quantity, $quantity, 6);

        if (bccomp($balance, '0', 6) < 0) {
            $this->fail('quantity', 'The batch holds only '.Decimal::trim($batch->available_quantity).' '.$batch->item->unit.'.');
        }

        $batch->forceFill(['available_quantity' => $balance, 'updated_by' => $user->id]);
        $old = $batch->exists ? Arr::map(Arr::only($batch->getDirty(), ['available_quantity', 'quality_status']), fn (mixed $value, string $field): mixed => $batch->getRawOriginal($field)) : null;
        $new = Arr::only($old === null ? $batch->getAttributes() : $batch->getDirty(), ['available_quantity', 'quality_status']);
        $batch->save();
        AuditLog::record("stock_{$type->value}", $batch, "{$batch->item->code}, batch {$batch->batch_number}", $old, [...$new, 'quantity' => $quantity, 'reference' => $movement['reference'] ?? null], $user->id);

        return $batch->entries()->create([
            ...Arr::only($movement, ['submission_key', 'entry_date', 'reference', 'notes', 'work_order_id', 'inspection_id', 'requested_quantity']),
            'item_id' => $batch->item_id,
            'type' => $type,
            'quantity' => $quantity,
            'balance_after' => $balance,
            'created_by' => $user->id,
        ]);
    }

    /**
     * A deactivated material takes no new receipts, issues or adjustments. What is already issued can
     * still come back, and quality control can still change the status of its batches.
     */
    private function ensureActive(Item $item, string $field): void
    {
        if (! Item::whereKey($item->id)->lockForUpdate()->firstOrFail()->isActive()) {
            $this->fail($field, "{$item->label()} is deactivated. Activate it in the Item Master first.");
        }
    }

    private function ensureIssuable(?MaterialBatch $batch): void
    {
        if ($batch === null) {
            $this->fail('batch_id', 'Select a batch of this material.');
        }

        if (! $batch->isUsable()) {
            $this->fail('batch_id', "Batch {$batch->batch_number} cannot be issued: its status is {$batch->currentStatus()->label()}.");
        }
    }

    /**
     * A delivery moves its request to partially received or received.
     */
    private function updateRequest(MaterialBatch $batch, User $user): void
    {
        if ($batch->material_request_id === null) {
            return;
        }

        $request = MaterialRequest::lockForUpdate()->findOrFail($batch->material_request_id);
        $received = $request->batches()->get()->reduce(fn (string $sum, MaterialBatch $batch): string => bcadd($sum, $batch->received_quantity, 6), '0');

        $request->update([
            'status' => bccomp($received, $request->quantityToReceive(), 6) >= 0 ? MaterialRequestStatus::Received : MaterialRequestStatus::PartiallyReceived,
            'updated_by' => $user->id,
        ]);
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
