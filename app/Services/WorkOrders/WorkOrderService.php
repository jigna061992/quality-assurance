<?php

namespace App\Services\WorkOrders;

use App\Enums\WorkOrderStatus;
use App\Models\Bom;
use App\Models\BomItem;
use App\Models\Item;
use App\Models\RoutingStep;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use App\Support\Terminology;
use App\Support\UnitConverter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates and releases work orders, and makes every status change.
 */
class WorkOrderService
{
    public function __construct(private MaterialRequirementService $requirements, private MaterialBalances $balances) {}

    /**
     * Read the order again and keep others from changing it until the transaction ends.
     */
    public function lock(WorkOrder $order): WorkOrder
    {
        return WorkOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data  Validated by StoreWorkOrderRequest.
     *
     * @throws ValidationException
     */
    public function create(array $data, User $user): WorkOrder
    {
        return DB::transaction(function () use ($data, $user): WorkOrder {
            $order = WorkOrder::create([...$this->attributes($data), 'created_by' => $user->id, 'updated_by' => $user->id]);
            $this->log($order, null, app(Terminology::class)->translate('Work order created.'), $user);

            return $order;
        });
    }

    /**
     * @param  array<string, mixed>  $data  Validated by StoreWorkOrderRequest.
     *
     * @throws ValidationException
     */
    public function updateDraft(WorkOrder $order, array $data, User $user): void
    {
        DB::transaction(function () use ($order, $data, $user): void {
            $order = $this->lock($order);

            if (! $order->isDraft()) {
                $this->fail('status', 'Only a draft can be edited.');
            }

            $order->fill($this->attributes($data));
            $changes = collect($order->getDirty())->map(fn (mixed $value, string $field): string => str_ends_with($field, '_id') || $field === 'custom_values'
                ? ucfirst(str_replace('_', ' ', preg_replace('/_id$/', '', $field))).' changed'
                : sprintf('%s: %s to %s', ucfirst(str_replace('_', ' ', $field)), $this->displayValue($order->getRawOriginal($field)), $this->displayValue($value)));

            if ($changes->isNotEmpty()) {
                $order->fill(['updated_by' => $user->id])->save();
                $this->log($order, $order->status, 'Edited. '.$changes->join(', ').'.', $user);
            }
        });
    }

    /**
     * Copy the active BOM and routing into the order. From then on the order never looks at the BOM again.
     *
     * @param  int  $bomId  The BOM the user saw, to detect that another version was activated since.
     *
     * @throws ValidationException
     */
    public function release(WorkOrder $order, int $bomId, ?string $shortageReason, User $user): void
    {
        DB::transaction(function () use ($order, $bomId, $shortageReason, $user): void {
            $order = $this->lock($order);
            $this->ensureNext($order, WorkOrderStatus::Released);
            $bom = $this->activeBomOf($order->product_id, 'bom_id');
            Bom::whereKey($bom->id)->lockForUpdate()->first();

            if ($bom->id !== $bomId) {
                $this->fail('bom_id', "{$bom->number()} is now the active BOM. Check its materials, then release again.");
            }

            $availability = $this->requirements->availability($bom, $order->planned_quantity);
            $isShort = $this->requirements->isShort($availability);

            if ($isShort && blank($shortageReason)) {
                $short = $availability->filter(fn (array $row): bool => $row['shortage'] !== '0')
                    ->map(fn (array $row): string => "{$row['shortage']} {$row['item']->unit} of {$row['item']->name}")->join(', ', ' and ');
                $this->fail('shortage_reason', "Material is short: {$short}. Enter a reason to release anyway.");
            }

            $this->copyBom($order, $bom, $user);
            $order->fill(['bom_id' => $bom->id, 'unit' => $bom->unit]);
            $order->forceFill(['shortage_reason' => $isShort ? $shortageReason : null]);
            $this->moveTo($order, WorkOrderStatus::Released, $isShort ? "Released with a material shortage: {$shortageReason}" : null, $user);
        });
    }

    /**
     * Hold, resume, complete, close or cancel.
     *
     * @throws ValidationException
     */
    public function changeStatus(WorkOrder $order, WorkOrderStatus $status, ?string $reason, User $user): void
    {
        DB::transaction(function () use ($order, $status, $reason, $user): void {
            $order = $this->lock($order);
            $this->ensureNext($order, $status);
            $isResumed = $order->status === WorkOrderStatus::OnHold && $status !== WorkOrderStatus::Cancelled;

            // These two happen through release and through the first issue or entry.
            if ($status === WorkOrderStatus::Released && ! $isResumed || $status === WorkOrderStatus::InProgress && ! $isResumed) {
                $this->fail('status', "Use the release, material issue or progress page to make the order {$status->label()}.");
            }

            if ($status->needsReason() && blank($reason)) {
                $this->fail('reason', 'Enter a reason.');
            }

            $blockers = $this->blockers($order, $status);

            if ($blockers !== []) {
                $this->fail('status', implode(' ', $blockers));
            }

            $order->forceFill(['status_before_hold' => $status === WorkOrderStatus::OnHold ? $order->status : null]);
            $this->moveTo($order, $status, $reason, $user);
        });
    }

    /**
     * The first material issue or progress entry puts a released order in progress.
     */
    public function start(WorkOrder $order, string $reason, User $user): void
    {
        if ($order->status === WorkOrderStatus::Released) {
            $this->moveTo($order, WorkOrderStatus::InProgress, $reason, $user);
        }
    }

    /**
     * What still has to happen before the order can get the status.
     *
     * @return list<string>
     */
    public function blockers(WorkOrder $order, WorkOrderStatus $status): array
    {
        if (! in_array($status, [WorkOrderStatus::Completed, WorkOrderStatus::Closed, WorkOrderStatus::Cancelled], true)) {
            return [];
        }

        $order->loadMissing(WorkOrder::FLOW_RELATIONS);
        $flow = new ProductionFlow($order);
        $blockers = [];

        if ($status !== WorkOrderStatus::Cancelled) {
            foreach ($flow->steps as $step) {
                if ($this->isPositive($flow->totalWaitingAt($step))) {
                    $blockers[] = "Still waiting at {$step->process_name}: ".Decimal::trim($flow->totalWaitingAt($step))." {$order->unit}.";
                }
            }
        }

        if ($this->isPositive($flow->pendingInspection())) {
            $blockers[] = 'Waiting for final inspection: '.Decimal::trim($flow->pendingInspection())." {$order->unit}.";
        }

        if ($status !== WorkOrderStatus::Completed) {
            foreach ($this->balances->of($order) as $balance) {
                if ($this->isPositive($balance['unused'])) {
                    $blockers[] = Decimal::trim($balance['unused'])." {$balance['item']->unit} of {$balance['item']->label()} is issued but not used. Return it to the store"
                        .($status === WorkOrderStatus::Cancelled ? ', or record the pieces made from it as rejected.' : '.');
                }
            }
        }

        return $blockers;
    }

    /**
     * @param  array{machine_id?: ?int, operator_id?: ?int}  $data
     */
    public function assign(WorkOrderStep $step, array $data, User $user): void
    {
        $step->update([...$data, 'updated_by' => $user->id]);
    }

    /**
     * @throws ValidationException
     */
    public function activeBomOf(int $productId, string $field = 'product_id'): Bom
    {
        $product = Item::products()->active()->with(['activeBom.items', 'activeBom.routingSteps'])->find($productId);
        $bom = $product?->activeBom;

        return match (true) {
            $product === null => $this->fail($field, 'Select an active finished product.'),
            $bom === null => $this->fail($field, "{$product->label()} has no active BOM."),
            $bom->routingSteps->isEmpty() || $bom->items->isEmpty() => $this->fail($field, 'The active BOM needs at least one material and one routing step.'),
            default => $bom->setRelation('product', $product),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        $bom = $this->activeBomOf((int) $data['product_id']);
        $extra = $data['extra_quantity'] ?? '0';

        if (UnitConverter::isCounted($bom->unit)) {
            foreach (['order_quantity' => $data['order_quantity'], 'extra_quantity' => $extra] as $field => $quantity) {
                if (! UnitConverter::isWhole($quantity)) {
                    $this->fail($field, 'Enter a whole number of pieces.');
                }
            }
        }

        return [
            ...$data,
            'extra_quantity' => $extra,
            'planned_quantity' => bcadd($data['order_quantity'], $extra, 6),
            'bom_id' => $bom->id,
            'unit' => $bom->unit,
        ];
    }

    private function copyBom(WorkOrder $order, Bom $bom, User $user): void
    {
        $audit = ['created_by' => $user->id, 'updated_by' => $user->id];
        $bom->load(['routingSteps.machineGroup', 'routingSteps.machineType', 'items.item', 'items.routingStep']);

        $order->steps()->createMany($bom->routingSteps->map(fn (RoutingStep $step): array => [
            ...$step->only(['step_number', 'process_id', 'process_name', 'machine_group_id', 'machine_type_id', 'machine_id', 'setup_minutes', 'run_minutes_per_piece', 'batch_minutes', 'inspection_required', 'operation_description']),
            'machine_group_name' => $step->machineGroup?->name,
            'machine_type_name' => $step->machineType?->name,
            ...$audit,
        ])->all());

        $order->materials()->createMany($this->requirements->lines($bom, $order->planned_quantity)->map(fn (array $row): array => [
            ...$this->lineAttributes($row['line']),
            'base_quantity' => $bom->base_quantity,
            'required_quantity' => $row['required_quantity'],
            'stock_quantity' => $row['stock_quantity'],
            ...$audit,
        ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function lineAttributes(BomItem $line): array
    {
        return [
            'item_id' => $line->item_id,
            'step_number' => $line->routingStep?->step_number,
            'quantity_per_base' => $line->quantity,
            'wastage_percent' => $line->wastage_percent,
            'unit' => $line->unit,
        ];
    }

    private function moveTo(WorkOrder $order, WorkOrderStatus $status, ?string $reason, User $user): void
    {
        $previous = $order->status;
        $order->forceFill(['status' => $status, 'updated_by' => $user->id])->save();
        $this->log($order, $previous, $reason, $user);
    }

    private function log(WorkOrder $order, ?WorkOrderStatus $previous, ?string $reason, User $user): void
    {
        $order->statusLogs()->create(['from_status' => $previous, 'to_status' => $order->status, 'reason' => $reason, 'changed_by' => $user->id]);
    }

    private function ensureNext(WorkOrder $order, WorkOrderStatus $status): void
    {
        if (! in_array($status, $order->status->nextStatuses($order->status_before_hold), true)) {
            $this->fail('status', "A work order cannot change from {$order->status->label()} to {$status->label()}.");
        }
    }

    private function displayValue(mixed $value): string
    {
        return match (true) {
            blank($value) => 'empty',
            is_numeric($value) => Decimal::trim((string) $value),
            default => str((string) $value)->before(' 00:00:00')->toString(),
        };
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
