<?php

namespace App\Services\WorkOrders;

use App\Models\FinishedLot;
use App\Models\Machine;
use App\Models\ProductionEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records progress. The work order is locked for each entry, so two operators can never record more
 * pieces than there are. Entry, finished lot and material used are saved together or not at all.
 */
class ProductionEntryService
{
    public function __construct(private WorkOrderService $workOrders, private MaterialBalances $balances) {}

    /**
     * Pieces accepted at the last step are divided over finished lots; each lot gets its own entry.
     *
     * @param  array<string, mixed>  $data  Validated by StoreProductionEntryRequest.
     * @return Collection<int, ProductionEntry>
     *
     * @throws ValidationException
     */
    public function record(WorkOrderStep $step, array $data, User $user): Collection
    {
        return DB::transaction(function () use ($step, $data, $user): Collection {
            $order = $this->workOrders->lock($step->workOrder);

            if (ProductionEntry::where('submission_key', $data['submission_key'])->exists()) {
                $this->fail('submission_key', 'This entry was already recorded. Open the form again to enter another one.');
            }

            if (! $order->isOpenForProduction()) {
                $this->fail('accepted_quantity', "Progress cannot be recorded while the work order is {$order->status->label()}.");
            }

            $order->load([...WorkOrder::FLOW_RELATIONS, 'materials.item']);
            $flow = new ProductionFlow($order);
            $lot = $this->reworkLot($order, $data['rework_lot_id'] ?? null);
            $this->ensurePiecesWait($flow, $step, $lot, $data);
            $this->ensureMachineFits($step, $data['machine_id'] ?? null);
            $reworkStep = $this->reworkStep($order, $step, $data);

            $attributes = [
                ...collect($data)->only(['machine_id', 'operator_id', 'started_at', 'ended_at', 'accepted_quantity', 'rework_quantity', 'rejected_quantity', 'downtime_reason', 'notes', 'submission_key'])->all(),
                'work_order_step_id' => $step->id,
                'rework_step_id' => $reworkStep?->id,
                'rework_lot_id' => $lot?->id,
                'created_by' => $user->id,
            ];

            // Reworked pieces took their material when they were first made.
            $entries = $lot !== null
                ? new Collection([$order->productionEntries()->create([...$attributes, 'finished_lot_id' => $flow->isLast($step) && $this->isPositive($data['accepted_quantity']) ? $lot->id : null])])
                : $this->recordNewPieces($order, $flow, $step, $attributes, $user);

            $this->workOrders->start($order, 'Production started.', $user);

            return $entries;
        });
    }

    /**
     * Undo an entry with an equal negative one. Both stay visible.
     *
     * @throws ValidationException
     */
    public function reverse(ProductionEntry $entry, string $reason, User $user): ProductionEntry
    {
        // Read before the transaction: on MySQL the first plain read inside it fixes what it can see,
        // so the lock must come first or pieces recorded meanwhile would be missed.
        $order = $entry->workOrder;

        return DB::transaction(function () use ($order, $entry, $reason, $user): ProductionEntry {
            $order = $this->workOrders->lock($order);

            if (! $order->isOpenForProduction()) {
                $this->fail('reason', "Entries cannot be reversed while the work order is {$order->status->label()}.");
            }

            if ($entry->reverses_entry_id !== null || $entry->reversal()->exists()) {
                $this->fail('reason', 'This entry was already reversed.');
            }

            $negative = fn (string $quantity): string => bcmul($quantity, '-1', 6);
            $reversal = $order->productionEntries()->create([
                ...$entry->only(['work_order_step_id', 'machine_id', 'operator_id', 'started_at', 'ended_at', 'rework_step_id', 'rework_lot_id', 'finished_lot_id']),
                'accepted_quantity' => $negative($entry->accepted_quantity),
                'rework_quantity' => $negative($entry->rework_quantity),
                'rejected_quantity' => $negative($entry->rejected_quantity),
                'notes' => $reason,
                'reverses_entry_id' => $entry->id,
                'submission_key' => (string) str()->uuid(),
                'created_by' => $user->id,
            ]);

            foreach ($entry->materials as $material) {
                $reversal->materials()->create([...$material->only(['finished_lot_id', 'item_id', 'material_batch_id']), 'quantity' => $negative($material->quantity), 'created_by' => $user->id]);
            }

            if ($entry->finished_lot_id !== null && $entry->rework_lot_id === null) {
                $this->changeLotQuantity($entry->finishedLot, $reversal->accepted_quantity, $user);
            }

            if (! (new ProductionFlow($order->load(WorkOrder::FLOW_RELATIONS)))->isPossible()) {
                $this->fail('reason', 'The next step or quality control already used these pieces. Reverse those entries first.');
            }

            return $reversal;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return Collection<int, ProductionEntry>
     */
    private function recordNewPieces(WorkOrder $order, ProductionFlow $flow, WorkOrderStep $step, array $attributes, User $user): Collection
    {
        $consumption = new MaterialConsumption($order, $this->balances->of($order), $flow);
        $entries = new Collection;

        if ($flow->isLast($step)) {
            foreach ($consumption->finish($attributes['accepted_quantity']) as $chunk) {
                $lot = $this->lotFor($order, $chunk['batch_key'], $user);
                $this->changeLotQuantity($lot, $chunk['quantity'], $user);
                $entry = $order->productionEntries()->create([...$attributes, 'accepted_quantity' => $chunk['quantity'], 'finished_lot_id' => $lot->id]);
                $this->saveUsedMaterial($entry, $chunk['used'], $user, $lot);
                $entries->push($entry);
                // Rework and rejects belong to the submitted form once, not once per lot.
                $attributes = [...$attributes, 'rework_quantity' => '0', 'rejected_quantity' => '0', 'rework_step_id' => null];
            }
        }

        $entry = $entries->first() ?? $order->productionEntries()->create($attributes);

        if ($this->isPositive($entry->rejected_quantity)) {
            $this->saveUsedMaterial($entry, $consumption->reject($entry->rejected_quantity, $step->step_number), $user);
        }

        return $entries->isEmpty() ? new Collection([$entry]) : $entries;
    }

    /**
     * The lot made from these batches, or the next one: FG-A, FG-B and so on.
     */
    private function lotFor(WorkOrder $order, string $batchKey, User $user): FinishedLot
    {
        $letter = 'A';

        for ($number = $order->lots()->count(); $number > 0; $number--) {
            $letter = str_increment($letter);
        }

        return $order->lots()->firstOrCreate(['batch_key' => $batchKey], [
            'item_id' => $order->product_id,
            'lot_number' => "FG-{$letter}",
            'quantity' => '0',
            'production_date' => today(),
            'created_by' => $user->id,
        ]);
    }

    private function changeLotQuantity(FinishedLot $lot, string $change, User $user): void
    {
        $lot->update(['quantity' => bcadd($lot->quantity, $change, 6), 'updated_by' => $user->id]);
    }

    /**
     * @param  list<array{item_id: int, material_batch_id: int, quantity: string}>  $used
     */
    private function saveUsedMaterial(ProductionEntry $entry, array $used, User $user, ?FinishedLot $lot = null): void
    {
        foreach ($used as $row) {
            $entry->materials()->create([...$row, 'finished_lot_id' => $lot?->id, 'created_by' => $user->id]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ensurePiecesWait(ProductionFlow $flow, WorkOrderStep $step, ?FinishedLot $lot, array $data): void
    {
        $quantity = bcadd(bcadd($data['accepted_quantity'], $data['rework_quantity'], 6), $data['rejected_quantity'], 6);

        if (! $this->isPositive($quantity)) {
            $this->fail('accepted_quantity', 'Enter an accepted, rework or rejected quantity.');
        }

        $waiting = $flow->waitingAt($step, $lot?->id);

        if (bccomp($quantity, $waiting, 6) > 0) {
            $previous = $flow->previous($step);
            $origin = match (true) {
                $lot !== null => "sent back from {$lot->lot_number}",
                $previous !== null => "accepted by {$previous->process_name} and not processed yet",
                default => 'left of the planned quantity',
            };
            $this->fail('accepted_quantity', 'Only '.Decimal::trim($waiting)." can be entered: that is what is {$origin}. You entered ".Decimal::trim($quantity).'.');
        }
    }

    private function ensureMachineFits(WorkOrderStep $step, ?int $machineId): void
    {
        if ($machineId !== null && ! $step->accepts(Machine::with('machineType')->findOrFail($machineId))) {
            $this->fail('machine_id', "Select an active machine for {$step->process_name}.");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function reworkStep(WorkOrder $order, WorkOrderStep $step, array $data): ?WorkOrderStep
    {
        if (! $this->isPositive($data['rework_quantity'])) {
            return null;
        }

        $reworkStep = $order->steps->find($data['rework_step_id'] ?? null);

        if ($reworkStep === null || $reworkStep->step_number > $step->step_number) {
            $this->fail('rework_step_id', 'Select the step that does the rework: this step or an earlier one.');
        }

        return $reworkStep;
    }

    private function reworkLot(WorkOrder $order, ?int $lotId): ?FinishedLot
    {
        if ($lotId === null) {
            return null;
        }

        return $order->lots->find($lotId) ?? $this->fail('rework_lot_id', 'Select a lot of this work order.');
    }

    private function isPositive(string $quantity): bool
    {
        return bccomp($quantity, '0', 6) > 0;
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
