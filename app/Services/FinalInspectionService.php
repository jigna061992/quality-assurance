<?php

namespace App\Services;

use App\Enums\InspectionStatus;
use App\Enums\WorkOrderStatus;
use App\Models\FinishedLot;
use App\Models\Inspection;
use App\Models\InspectionPlan;
use App\Models\InspectionPlanItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrders\WorkOrderService;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use App\Support\UnitConverter;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Final inspection of finished lots. Accepted pieces enter stock in the same transaction, rework
 * goes back to a production step, and rejected pieces need a defect and a reason.
 *
 * Accepting pieces although a line failed waits for a Quality Manager: until the decision the
 * inspection has no effect on stock or production.
 */
class FinalInspectionService
{
    private const SIGNED_DECIMAL = '/\A-?\d{1,9}(\.\d{1,6})?\z/';

    public function __construct(private WorkOrderService $workOrders, private MaterialStockService $stock) {}

    /**
     * @param  array<string, mixed>  $data  Validated by StoreInspectionRequest.
     *
     * @throws ValidationException
     */
    public function record(FinishedLot $lot, array $data, User $user): Inspection
    {
        return $this->submit($lot, null, $data, $user);
    }

    /**
     * Replace a completed inspection by a new one for the same pieces. The old one stays visible.
     *
     * @param  array<string, mixed>  $data  Validated by StoreInspectionRequest.
     *
     * @throws ValidationException
     */
    public function correct(Inspection $original, array $data, User $user): Inspection
    {
        return $this->submit($original->lot, $original, $data, $user);
    }

    /**
     * Approve or refuse the acceptance of pieces of an inspection with a failed line. After a
     * refusal the pieces wait for a new inspection.
     *
     * @throws ValidationException
     */
    public function decide(Inspection $inspection, bool $isApproved, string $reason, User $user): Inspection
    {
        $lot = $inspection->lot;
        $order = $lot->workOrder;

        return DB::transaction(function () use ($inspection, $lot, $order, $isApproved, $reason, $user): Inspection {
            $order = $this->lockOpenOrder($order);
            $inspection = Inspection::findOrFail($inspection->id);

            if (! $inspection->isAwaitingApproval()) {
                $this->fail('decision', "{$inspection->number()} does not wait for a decision any more.");
            }

            $inspection->fill(['decided_by' => $user->id, 'decided_at' => now(), 'decision_reason' => $reason]);

            if (! $isApproved) {
                $inspection->fill(['status' => InspectionStatus::Refused])->save();

                return $inspection;
            }

            $this->loadLot($lot, $order);

            // Pieces may have been taken back in production since the inspection.
            if ($inspection->corrects_inspection_id === null && bccomp($inspection->inspected_quantity, $lot->pendingQuantity(), 6) > 0) {
                $this->fail('decision', 'Only '.Decimal::trim($lot->pendingQuantity()).' pieces of this lot still wait for inspection. Refuse this result and inspect the lot again.');
            }

            $this->complete($inspection, $lot, $order, $user);

            return $inspection;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function submit(FinishedLot $lot, ?Inspection $original, array $data, User $user): Inspection
    {
        // Read before the transaction: on MySQL the first plain read inside it fixes what it can
        // see, so the lock must come first.
        $order = $lot->workOrder;

        return DB::transaction(function () use ($lot, $order, $original, $data, $user): Inspection {
            $order = $this->lockOpenOrder($order);

            if (Inspection::where('submission_key', $data['submission_key'])->exists()) {
                $this->fail('submission_key', 'This inspection was already recorded.');
            }

            $this->loadLot($lot, $order);

            if ($lot->undecidedInspection !== null) {
                $this->fail('accepted_quantity', "{$lot->undecidedInspection->number()} of this lot still waits for the decision of the Quality Manager.");
            }

            $original = $original === null ? null : Inspection::findOrFail($original->id);

            if ($original !== null && ! $original->isCompleted()) {
                $this->fail('correction_reason', "{$original->number()} is {$original->status->label()} and cannot be corrected.");
            }

            $total = $this->checkTotal($data, $original?->inspected_quantity ?? $lot->pendingQuantity());
            $plan = $this->activePlan($lot, (int) $data['inspection_plan_id']);
            $results = $this->results($plan, $data['results'] ?? [], $total, $order->unit, $user);
            $needsApproval = in_array(false, array_column($results, 'passed'), true) && bccomp($data['accepted_quantity'], '0', 6) > 0;

            $inspection = $lot->inspectionHistory()->create([
                ...Arr::only($data, ['accepted_quantity', 'rework_quantity', 'rejected_quantity', 'notes', 'custom_values', 'photo_path', 'inspected_at', 'submission_key']),
                'work_order_id' => $order->id,
                'inspection_plan_id' => $plan->id,
                'status' => InspectionStatus::AwaitingApproval,
                'inspected_quantity' => $total,
                'rework_step_id' => $this->reworkStepId($order, $data),
                'corrects_inspection_id' => $original?->id,
                'correction_reason' => $original === null ? null : $data['correction_reason'],
                'inspected_by' => $user->id,
            ]);
            $inspection->results()->createMany($results);
            $this->saveDefects($inspection, $data['defects'] ?? []);

            if (! $needsApproval) {
                $this->complete($inspection, $lot, $order, $user);
            }

            return $inspection;
        });
    }

    /**
     * From here on the inspection counts: stock, rework and reports follow it.
     */
    private function complete(Inspection $inspection, FinishedLot $lot, WorkOrder $order, User $user): void
    {
        $original = $inspection->corrects_inspection_id === null ? null : Inspection::findOrFail($inspection->corrects_inspection_id);
        $original?->update(['status' => InspectionStatus::Corrected]);
        $inspection->fill(['status' => InspectionStatus::Completed])->save();
        $this->changeStock($inspection, bcsub($inspection->accepted_quantity, $original?->accepted_quantity ?? '0', 6), $lot, $order, $user);

        if (! (new ProductionFlow($order->load(WorkOrder::FLOW_RELATIONS)))->isPossible()) {
            $this->fail('rework_quantity', 'Production already worked on the pieces that were sent to rework. Reverse those entries first.');
        }
    }

    /**
     * @param  string  $change  Accepted pieces; negative when a correction accepts fewer than before.
     */
    private function changeStock(Inspection $inspection, string $change, FinishedLot $lot, WorkOrder $order, User $user): void
    {
        if (bccomp($change, '0', 6) === 0) {
            return;
        }

        [$multiplier, $divisor] = UnitConverter::ratio($order->unit, $lot->item->unit);
        $quantity = Decimal::divide(Decimal::multiply(ltrim($change, '-'), $multiplier), $divisor);
        $movement = [
            'submission_key' => $inspection->submission_key,
            'entry_date' => today()->toDateString(),
            'reference' => $order->number(),
            'notes' => $inspection->corrects_inspection_id === null ? 'Accepted in final inspection.' : "Correction of final inspection: {$inspection->correction_reason}",
            'work_order_id' => $order->id,
            'inspection_id' => $inspection->id,
        ];

        if (bccomp($change, '0', 6) > 0) {
            $this->stock->receiveFinishedGoods($lot->item, $lot->stockNumber(), $quantity, $movement, $user);
        } else {
            $this->stock->adjust($lot->item->batches()->with('item')->where('batch_number', $lot->stockNumber())->firstOrFail(), "-{$quantity}", $movement, $user);
        }
    }

    /**
     * @throws ValidationException
     */
    private function lockOpenOrder(WorkOrder $order): WorkOrder
    {
        $order = $this->workOrders->lock($order);

        if (! in_array($order->status, [WorkOrderStatus::InProgress, WorkOrderStatus::OnHold], true)) {
            $this->fail('accepted_quantity', "Pieces cannot be inspected while the work order is {$order->status->label()}.");
        }

        return $order;
    }

    private function loadLot(FinishedLot $lot, WorkOrder $order): void
    {
        $lot->load(['item', 'productionEntries', 'inspections', 'undecidedInspection'])->setRelation('workOrder', $order);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return string Accepted + rework + rejected.
     *
     * @throws ValidationException
     */
    private function checkTotal(array $data, string $expected): string
    {
        $total = bcadd(bcadd($data['accepted_quantity'], $data['rework_quantity'], 6), $data['rejected_quantity'], 6);

        if (bccomp($expected, '0', 6) <= 0) {
            $this->fail('accepted_quantity', 'No pieces of this lot wait for inspection.');
        }

        if (bccomp($total, $expected, 6) !== 0) {
            $this->fail('accepted_quantity', 'Accepted, rework and rejected must add up to the '.Decimal::trim($expected).' inspected pieces. You entered '.Decimal::trim($total).'.');
        }

        return $total;
    }

    /**
     * The plan that was on the form, provided it is still the active one.
     *
     * @throws ValidationException
     */
    private function activePlan(FinishedLot $lot, int $planId): InspectionPlan
    {
        $plan = InspectionPlan::active()->with('items')->where('item_id', $lot->item_id)->first()
            ?? $this->fail('inspection_plan_id', 'This product has no active inspection plan. A Quality Manager has to activate one first.');

        if ($plan->id !== $planId) {
            $this->fail('inspection_plan_id', 'Another inspection plan was activated meanwhile. Open the inspection again.');
        }

        return $plan;
    }

    /**
     * Check every sample against the limits of the plan.
     *
     * @param  array<int, array<int, ?string>>  $input  Plan line id => sample index => value.
     * @return list<array<string, mixed>>
     *
     * @throws ValidationException
     */
    private function results(InspectionPlan $plan, array $input, string $quantity, string $unit, User $user): array
    {
        if (array_diff(array_keys($input), $plan->items->modelKeys()) !== []) {
            $this->fail('inspection_plan_id', 'The inspection plan was changed meanwhile. Open the inspection again.');
        }

        $results = [];
        $errors = [];

        foreach ($plan->items as $item) {
            foreach (range(1, $item->samplesFor($quantity, $unit)) as $sample) {
                $value = trim((string) ($input[$item->id][$sample - 1] ?? ''));

                if ($value === '' || preg_match($item->isMeasured() ? self::SIGNED_DECIMAL : '/\A[01]\z/', $value) !== 1) {
                    $errors["results.{$item->id}"] ??= $item->isMeasured()
                        ? "{$item->parameter}: enter a measured value for every sample."
                        : "{$item->parameter}: select Yes or No for every sample.";

                    continue;
                }

                $results[] = [
                    ...$this->planLine($item),
                    'sample_number' => $sample,
                    'measured_value' => $item->isMeasured() ? $value : null,
                    'answer' => $item->isMeasured() ? null : $value === '1',
                    'passed' => $item->passes($value),
                    'created_by' => $user->id,
                ];
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $results;
    }

    /**
     * @return array<string, mixed>
     */
    private function planLine(InspectionPlanItem $item): array
    {
        return $item->only(['line_number', 'parameter', 'type', 'unit', 'minimum', 'maximum']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function reworkStepId(WorkOrder $order, array $data): ?int
    {
        if (bccomp($data['rework_quantity'], '0', 6) === 0) {
            return null;
        }

        return $order->steps()->find($data['rework_step_id'] ?? null)?->id
            ?? $this->fail('rework_step_id', 'Select the production step that does the rework.');
    }

    /**
     * @param  list<array{defect_id: int, quantity: string, reason: string}>  $rows
     */
    private function saveDefects(Inspection $inspection, array $rows): void
    {
        $total = array_reduce($rows, fn (string $sum, array $row): string => bcadd($sum, $row['quantity'], 6), '0');

        if (bccomp($total, $inspection->rejected_quantity, 6) !== 0) {
            $this->fail('defects', 'Give a defect and a reason for every rejected piece: '.Decimal::trim($inspection->rejected_quantity).' rejected, '.Decimal::trim($total).' explained.');
        }

        $inspection->defects()->createMany($rows);
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
