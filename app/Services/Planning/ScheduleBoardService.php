<?php

namespace App\Services\Planning;

use App\Enums\MachineAvailability;
use App\Enums\StepStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Machine;
use App\Models\ScheduleSlot;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use App\Support\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Data of the schedule board: jobs, machines and where to draw them.
 *
 * A job is a work order step with everything the board and its dialog show.
 *
 * @phpstan-type Job array<string, mixed>
 */
class ScheduleBoardService
{
    /** @var array<int, int> Number of days => pixels per hour */
    private const SCALES = [1 => 90, 3 => 54, 7 => 30];

    /** @var Collection<int, Machine> */
    private Collection $machines;

    /**
     * @return array<string, mixed>
     */
    public function board(CarbonImmutable $from, int $numberOfDays): array
    {
        $calendar = WorkingCalendar::current();
        $days = array_map(fn (int $offset): CarbonImmutable => $from->addDays($offset), range(0, $numberOfDays - 1));
        $this->machines = Machine::with('machineType.machineGroup')->orderBy('code')->get();
        $jobs = $this->jobs();
        [$firstHour, $lastHour] = $calendar->hours();
        $scheduled = $jobs->filter(fn (array $job): bool => $job['slot']?->isValid() ?? false);
        $visible = $this->slotsBetween($from, $from->addDays($numberOfDays), $scheduled->pluck('step.id')->all());
        $scale = self::SCALES[$numberOfDays];
        $axis = ['days' => $days, 'firstHour' => $firstHour, 'lastHour' => $lastHour, 'pixelsPerHour' => $scale, 'dayWidth' => ($lastHour - $firstHour) * $scale];

        return [
            'axis' => $axis,
            'calendar' => $calendar,
            'unscheduled' => $jobs->filter(fn (array $job): bool => $job['slot'] === null && $job['isOpen'])->values(),
            'affected' => $jobs->filter(fn (array $job): bool => $job['slot'] !== null && ! $job['slot']->isValid())->values(),
            'scheduled' => $scheduled->sortBy('slot.start_at')->values(),
            'lanes' => $this->machines
                ->filter(fn (Machine $machine): bool => $machine->isActive() || $visible->contains('machine_id', $machine->id))
                ->sortBy(fn (Machine $machine): string => $machine->machineType->machineGroup->name.' '.$machine->code)
                ->map(fn (Machine $machine): array => [
                    'machine' => $machine,
                    'open' => $this->bars($calendar->windows(WorkingCalendar::minute($from), WorkingCalendar::minute($from->addDays($numberOfDays))), $axis),
                    'blocks' => $calendar->blocksOf($machine->id)->flatMap(fn ($block): array => array_map(
                        fn (array $bar): array => [...$bar, 'label' => $block->name],
                        $this->bars([['start' => WorkingCalendar::minute($block->start_at), 'end' => WorkingCalendar::minute($block->end_at)]], $axis),
                    )),
                    'jobs' => $visible->where('machine_id', $machine->id)->map(fn (ScheduleSlot $slot): array => [
                        'job' => $jobs->firstWhere('step.id', $slot->work_order_step_id) ?? $this->job($slot->step, $slot->step->workOrder->load(WorkOrder::FLOW_RELATIONS)),
                        'bars' => $this->bars($calendar->segments(WorkingCalendar::minute($slot->start_at), WorkingCalendar::minute($slot->end_at)), $axis),
                    ])->values(),
                ])->values(),
        ];
    }

    /**
     * Steps of all orders that are open for production or on hold, without the completed ones.
     *
     * @return \Illuminate\Support\Collection<int, Job>
     */
    private function jobs(): \Illuminate\Support\Collection
    {
        return WorkOrder::with(['product', ...WorkOrder::FLOW_RELATIONS, 'steps.scheduleSlot.machine'])
            ->whereIn('status', [...WorkOrderStatus::OPEN_FOR_PRODUCTION, WorkOrderStatus::OnHold])
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->flatMap(function (WorkOrder $order): array {
                $flow = new ProductionFlow($order);

                return $order->steps
                    ->filter(fn (WorkOrderStep $step): bool => $flow->stepStatus($step) !== StepStatus::Done)
                    ->map(fn (WorkOrderStep $step): array => $this->job($step, $order, $flow))
                    ->all();
            })
            ->values()
            ->toBase();
    }

    /**
     * @param  list<int>  $openStepIds
     * @return Collection<int, ScheduleSlot>
     */
    private function slotsBetween(CarbonImmutable $from, CarbonImmutable $to, array $openStepIds): Collection
    {
        $slots = ScheduleSlot::occupying()->during($from, $to)->orderBy('start_at')->get();
        // Finished work stays visible, but its orders were not loaded with the open jobs.
        $slots->whereNotIn('work_order_step_id', $openStepIds)->load(['step.scheduleSlot.machine', 'step.workOrder.product']);

        return $slots;
    }

    /**
     * @return Job
     */
    private function job(WorkOrderStep $step, WorkOrder $order, ?ProductionFlow $flow = null): array
    {
        $flow ??= new ProductionFlow($order);
        $slot = $step->scheduleSlot;
        $isDone = $flow->stepStatus($step) === StepStatus::Done;
        $previous = $flow->previous($step);
        $needsPrevious = ! $isDone && $previous !== null && $flow->stepStatus($previous) !== StepStatus::Done && ! ($order->steps->find($previous->id)->scheduleSlot?->isValid() ?? false);

        return [
            'step' => $step,
            'order' => $order,
            'slot' => $slot,
            'isOpen' => ! $isDone && $order->isOpenForProduction(),
            'isDone' => $isDone,
            'required' => ScheduleService::requiredMinutes($step, $order),
            'isLate' => $slot !== null && $slot->isValid() && $slot->end_at->startOfDay() > $order->due_date,
            'waitsFor' => $needsPrevious ? $previous->process_name : null,
            'machineIds' => $this->machines
                ->filter(fn (Machine $machine): bool => $machine->availability === MachineAvailability::Available && $step->accepts($machine))
                ->values()
                ->modelKeys(),
            'details' => [
                'Work order' => $order->number(),
                'Product' => $order->product->label(),
                'Routing step' => $step->label(),
                'Machine group' => implode(', ', array_filter([$step->machine_group_name, $step->machine_type_name])),
                'Planned quantity' => Decimal::trim($order->planned_quantity).' '.$order->unit,
                'Setup time' => Decimal::trim($step->setup_minutes).' min',
                'Run time' => Decimal::trim($step->run_minutes_per_piece).' min per piece',
                ...bccomp($step->batch_minutes, '0', 4) > 0 ? ['Batch time' => Decimal::trim($step->batch_minutes).' min'] : [],
                'Required' => Decimal::trim(ScheduleService::requiredMinutes($step, $order)).' min',
                'Due date' => $order->due_date->format('d M Y'),
            ],
        ];
    }

    /**
     * Position in pixels of periods on the axis, cut at the visible hours of each day.
     *
     * @param  list<array{start: int, end: int}>  $periods
     * @param  array{days: list<CarbonImmutable>, firstHour: int, lastHour: int, pixelsPerHour: int, dayWidth: int}  $axis
     * @return list<array{left: float, width: float}>
     */
    private function bars(array $periods, array $axis): array
    {
        $bars = [];

        foreach ($periods as $period) {
            foreach ($axis['days'] as $index => $day) {
                $midnight = WorkingCalendar::minute($day);
                $dayStart = $midnight + $axis['firstHour'] * 60;
                $start = max($period['start'], $dayStart);
                $end = min($period['end'], $midnight + $axis['lastHour'] * 60);

                if ($end > $start) {
                    $bars[] = ['left' => round($index * $axis['dayWidth'] + ($start - $dayStart) * $axis['pixelsPerHour'] / 60, 2), 'width' => round(($end - $start) * $axis['pixelsPerHour'] / 60, 2)];
                }
            }
        }

        return $bars;
    }
}
