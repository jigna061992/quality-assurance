<?php

namespace App\Support;

use App\Enums\StepStatus;
use App\Models\FinishedLot;
use App\Models\Inspection;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use Illuminate\Support\Collection;

/**
 * Where the pieces of a work order are, worked out from its production entries and inspections.
 *
 * A step receives the planned quantity (first step) or what the previous step accepted, plus the
 * rework sent to it. Pieces that come back from the inspection of a lot are followed separately,
 * so that they return to the same lot.
 */
final class ProductionFlow
{
    /** @var Collection<int, WorkOrderStep> */
    public readonly Collection $steps;

    /** @var array<int, array<int, array{accepted: string, rework: string, rejected: string, returned: string}>> Lot id (0: new production) => step id => totals */
    private array $totals = [];

    /** Needs WorkOrder::FLOW_RELATIONS. */
    public function __construct(private WorkOrder $order)
    {
        $this->steps = $order->steps;

        foreach ($order->productionEntries as $entry) {
            $lotId = (int) $entry->rework_lot_id;
            $this->add($lotId, $entry->work_order_step_id, 'accepted', $entry->accepted_quantity);
            $this->add($lotId, $entry->work_order_step_id, 'rework', $entry->rework_quantity);
            $this->add($lotId, $entry->work_order_step_id, 'rejected', $entry->rejected_quantity);

            if ($entry->rework_step_id !== null) {
                $this->add($lotId, $entry->rework_step_id, 'returned', $entry->rework_quantity);
            }
        }

        foreach ($order->lots as $lot) {
            foreach ($lot->inspections->whereNotNull('rework_step_id') as $inspection) {
                $this->add($lot->id, $inspection->rework_step_id, 'returned', $inspection->rework_quantity);
            }
        }
    }

    /**
     * Pieces of one stream that the step may process now.
     */
    public function waitingAt(WorkOrderStep $step, ?int $lotId = null): string
    {
        $lotId = (int) $lotId;
        $previous = $this->previous($step);
        $input = match (true) {
            $previous !== null => $this->total($lotId, $previous, 'accepted'),
            $lotId === 0 => $this->order->planned_quantity,
            default => '0',
        };
        $processed = bcadd(bcadd($this->total($lotId, $step, 'accepted'), $this->total($lotId, $step, 'rework'), 6), $this->total($lotId, $step, 'rejected'), 6);

        return bcsub(bcadd($input, $this->total($lotId, $step, 'returned'), 6), $processed, 6);
    }

    /**
     * Lots with pieces that quality control sent back and that wait at this step.
     *
     * @return Collection<int, array{lot: FinishedLot, quantity: string}>
     */
    public function reworkLotsAt(WorkOrderStep $step): Collection
    {
        return $this->order->lots
            ->map(fn (FinishedLot $lot): array => ['lot' => $lot, 'quantity' => $this->waitingAt($step, $lot->id)])
            ->filter(fn (array $row): bool => bccomp($row['quantity'], '0', 6) > 0)
            ->values();
    }

    public function totalWaitingAt(WorkOrderStep $step): string
    {
        return $this->order->lots->reduce(
            fn (string $sum, FinishedLot $lot): string => bcadd($sum, $this->waitingAt($step, $lot->id), 6),
            $this->waitingAt($step),
        );
    }

    /**
     * Pieces of the plan that are neither finished nor rejected.
     */
    public function remaining(): string
    {
        return $this->steps->reduce(fn (string $sum, WorkOrderStep $step): string => bcadd($sum, $this->totalWaitingAt($step), 6), '0');
    }

    /**
     * New pieces, without reworked ones, that used up material. Rejected pieces count from the given step on.
     */
    public function piecesConsuming(?int $fromStepNumber): string
    {
        $last = $this->steps->last();
        $accepted = $last === null ? '0' : $this->total(0, $last, 'accepted');

        return $this->steps
            ->filter(fn (WorkOrderStep $step): bool => $step->step_number >= (int) $fromStepNumber)
            ->reduce(fn (string $sum, WorkOrderStep $step): string => bcadd($sum, $this->total(0, $step, 'rejected'), 6), $accepted);
    }

    /**
     * @param  'accepted'|'rework'|'rejected'  $kind
     */
    public function recorded(WorkOrderStep $step, string $kind): string
    {
        return collect(array_keys($this->totals))->reduce(fn (string $sum, int $lotId): string => bcadd($sum, $this->total($lotId, $step, $kind), 6), '0');
    }

    public function rejectedInProduction(): string
    {
        return $this->steps->reduce(fn (string $sum, WorkOrderStep $step): string => bcadd($sum, $this->recorded($step, 'rejected'), 6), '0');
    }

    public function recordedRework(): string
    {
        return $this->steps->reduce(fn (string $sum, WorkOrderStep $step): string => bcadd($sum, $this->recorded($step, 'rework'), 6), '0');
    }

    /**
     * Pieces that passed the last step and were not sent back.
     */
    public function finished(): string
    {
        return bcsub(bcsub($this->order->planned_quantity, $this->remaining(), 6), $this->rejectedInProduction(), 6);
    }

    /**
     * Share of the plan that no longer waits at this step or an earlier one, 0 to 100.
     */
    public function stepPercent(WorkOrderStep $step): int
    {
        $waiting = $this->steps
            ->filter(fn (WorkOrderStep $other): bool => $other->step_number <= $step->step_number)
            ->reduce(fn (string $sum, WorkOrderStep $other): string => bcadd($sum, $this->totalWaitingAt($other), 6), '0');

        return (int) bcdiv(bcmul(bcsub($this->order->planned_quantity, $waiting, 6), '100', 6), $this->order->planned_quantity, 0);
    }

    /**
     * Average of the steps, rounded down so that 100 means finished.
     */
    public function percent(): int
    {
        return $this->steps->isEmpty() ? 0 : (int) floor($this->steps->avg(fn (WorkOrderStep $step): int => $this->stepPercent($step)));
    }

    public function stepStatus(WorkOrderStep $step): StepStatus
    {
        $recorded = bcadd(bcadd($this->recorded($step, 'accepted'), $this->recorded($step, 'rework'), 6), $this->recorded($step, 'rejected'), 6);

        return match (true) {
            $this->stepPercent($step) === 100 => StepStatus::Done,
            bccomp($recorded, '0', 6) > 0 => StepStatus::Running,
            default => StepStatus::Waiting,
        };
    }

    public function pendingInspection(): string
    {
        return $this->order->lots->reduce(fn (string $sum, FinishedLot $lot): string => bcadd($sum, $lot->pendingQuantity(), 6), '0');
    }

    /**
     * @param  'accepted_quantity'|'rework_quantity'|'rejected_quantity'  $column
     */
    public function inspected(string $column): string
    {
        return $this->order->lots->flatMap->inspections->reduce(fn (string $sum, Inspection $inspection): string => bcadd($sum, $inspection->{$column}, 6), '0');
    }

    /**
     * False when an entry would leave less than nothing at a step or in a lot.
     */
    public function isPossible(): bool
    {
        $isNegative = fn (string $quantity): bool => bccomp($quantity, '0', 6) < 0;
        $lotIds = [null, ...$this->order->lots->modelKeys()];

        return ! $this->steps->contains(fn (WorkOrderStep $step): bool => collect($lotIds)->contains(fn (?int $lotId): bool => $isNegative($this->waitingAt($step, $lotId))))
            && ! $this->order->lots->contains(fn (FinishedLot $lot): bool => $isNegative($lot->pendingQuantity()));
    }

    public function previous(WorkOrderStep $step): ?WorkOrderStep
    {
        return $this->steps->last(fn (WorkOrderStep $other): bool => $other->step_number < $step->step_number);
    }

    public function isLast(WorkOrderStep $step): bool
    {
        return $this->steps->last()?->is($step) ?? false;
    }

    private function total(int $lotId, WorkOrderStep $step, string $kind): string
    {
        return $this->totals[$lotId][$step->id][$kind] ?? '0';
    }

    private function add(int $lotId, int $stepId, string $kind, string $quantity): void
    {
        $this->totals[$lotId][$stepId][$kind] = bcadd($this->totals[$lotId][$stepId][$kind] ?? '0', $quantity, 6);
    }
}
