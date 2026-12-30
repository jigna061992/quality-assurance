<?php

namespace App\Services\Planning;

use App\Enums\DueStatus;
use App\Enums\StepStatus;
use App\Enums\WorkOrderStatus;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Support\ProductionFlow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Open work orders that are late, will finish late, or are due soon. Worked out from the due date
 * and the schedule each time, so the list is always current.
 */
class LateOrderService
{
    public const WARNING_DAYS = 3;

    /**
     * Most delayed first, then by due date.
     *
     * @return Collection<int, array{order: WorkOrder, status: DueStatus, completion: ?CarbonImmutable, delayDays: int, reasons: list<string>}>
     */
    public function rows(): Collection
    {
        return WorkOrder::with(['product', ...WorkOrder::FLOW_RELATIONS, 'steps.scheduleSlot'])
            ->whereNotIn('status', WorkOrderStatus::FINISHED)
            ->orderBy('due_date')
            ->get()
            ->map($this->row(...))
            ->filter()
            ->sortByDesc('delayDays')
            ->values();
    }

    /**
     * @return array{order: WorkOrder, status: DueStatus, completion: ?CarbonImmutable, delayDays: int, reasons: list<string>}|null
     */
    private function row(WorkOrder $order): ?array
    {
        $flow = new ProductionFlow($order);
        $openSteps = $order->steps->filter(fn (WorkOrderStep $step): bool => $flow->stepStatus($step) !== StepStatus::Done);
        $slots = $openSteps->map->scheduleSlot->filter(fn (?ScheduleSlot $slot): bool => $slot !== null && $slot->isValid());
        $completion = $slots->max('end_at');
        $due = $order->due_date->toImmutable();
        $today = today()->toImmutable();
        $isOverdue = $due < $today;
        $finishesLate = $completion !== null && $completion->startOfDay() > $due;

        $status = match (true) {
            $isOverdue => DueStatus::Overdue,
            $finishesLate => DueStatus::ScheduledLate,
            $due <= $today->addDays(self::WARNING_DAYS) => DueStatus::DueSoon,
            default => null,
        };

        if ($status === null) {
            return null;
        }

        $expected = max($completion?->startOfDay() ?? $today, $today);
        $affected = $openSteps->filter(fn (WorkOrderStep $step): bool => $step->scheduleSlot !== null && ! $step->scheduleSlot->isValid());
        $unscheduled = $openSteps->filter(fn (WorkOrderStep $step): bool => $step->scheduleSlot === null);

        return [
            'order' => $order,
            'status' => $status,
            'completion' => $completion,
            'delayDays' => max(0, (int) $due->diffInDays($expected)),
            'reasons' => array_values(array_filter([
                $isOverdue ? 'The due date has passed and the order is not completed.' : null,
                $finishesLate ? 'The schedule ends after the due date.' : null,
                $status === DueStatus::DueSoon ? ($due->equalTo($today) ? 'Due today.' : 'Due in '.trans_choice(':count day|:count days', (int) $today->diffInDays($due)).'.') : null,
                $order->isDraft() ? 'Not released yet.' : null,
                $order->status === WorkOrderStatus::OnHold ? 'The order is on hold.' : null,
                $affected->isEmpty() ? null : 'Must be rescheduled: '.$affected->implode('process_name', ', ').'.',
                $unscheduled->isEmpty() ? null : 'Not scheduled: '.$unscheduled->implode('process_name', ', ').'.',
                ! $order->isDraft() && $openSteps->isEmpty() ? 'Production is finished; the inspection or the completion of the order is open.' : null,
            ])),
        ];
    }
}
