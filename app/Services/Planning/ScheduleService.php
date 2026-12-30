<?php

namespace App\Services\Planning;

use App\Enums\MachineAvailability;
use App\Enums\ScheduleStatus;
use App\Enums\StepStatus;
use App\Models\Machine;
use App\Models\ScheduleChange;
use App\Models\ScheduleSlot;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderStep;
use App\Services\WorkOrders\WorkOrderService;
use App\Support\Decimal;
use App\Support\ProductionFlow;
use App\Support\WorkingCalendar;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that writes schedule slots. Every change is checked again under a lock on the
 * order and the machine, and leaves a ScheduleChange. The planner decides; nothing is optimised.
 */
class ScheduleService
{
    public const TIME_FORMAT = 'd M Y H:i';

    private const DEADLOCK_ATTEMPTS = 3;

    public function __construct(private WorkOrderService $workOrders, private MachineLoadService $load) {}

    /**
     * Setup minutes + run minutes per piece × planned quantity, plus the fixed batch time of a
     * batch process, which is zero for all others.
     */
    public static function requiredMinutes(WorkOrderStep $step, WorkOrder $order): string
    {
        $run = Decimal::multiply($step->run_minutes_per_piece, $order->planned_quantity);

        return bcadd(Decimal::add(Decimal::add($step->setup_minutes, $step->batch_minutes), $run), '0', 4);
    }

    /**
     * Put a step on a machine, or move it there.
     *
     * @param  CarbonImmutable|null  $end  Only to reserve more time than required.
     * @param  bool  $allowCarryOver  The planner accepts that the job continues on a later working day.
     *
     * @throws ValidationException
     */
    public function place(WorkOrderStep $step, int $machineId, CarbonImmutable $start, ?CarbonImmutable $end, bool $allowCarryOver, User $user): ScheduleSlot
    {
        // Read before the transaction: on MySQL the first plain read inside it fixes what it can see,
        // so the locks must come first or a job placed meanwhile would be missed.
        $order = $step->workOrder;

        return DB::transaction(function () use ($order, $step, $machineId, $start, $end, $allowCarryOver, $user): ScheduleSlot {
            $order = $this->workOrders->lock($order);
            $machine = Machine::whereKey($machineId)->lockForUpdate()->firstOrFail();
            $order->load([...WorkOrder::FLOW_RELATIONS, 'steps.scheduleSlot']);
            $step = $order->steps->find($step->id);
            $flow = new ProductionFlow($order);

            if (! $order->isOpenForProduction()) {
                $this->fail('step', "{$order->number()} is {$order->status->label()}. Only released work orders can be scheduled.");
            }

            if ($flow->stepStatus($step) === StepStatus::Done) {
                $this->fail('step', "{$step->process_name} of {$order->number()} is already completed.");
            }

            $this->ensureMachineSuits($step, $machine->load('machineType.machineGroup'));
            $required = self::requiredMinutes($step, $order);
            $calendar = WorkingCalendar::current();
            [$from, $to] = $this->workingTime($calendar, $start, $end, $required);
            $segments = $calendar->segments($from, $to);
            $block = $calendar->blockIn($machine->id, $segments);

            if ($block !== null) {
                $this->fail('start_at', "{$machine->label()} is unavailable from {$block->start_at->format(self::TIME_FORMAT)} to {$block->end_at->format(self::TIME_FORMAT)}: {$block->name}. The job would run from {$this->span($from, $to)}.");
            }

            $this->ensureStepOrder($flow, $step, $from, $to);
            $this->ensureMachineIsFree($step, $machine, $from, $to);

            $slot = $this->save($step, $machine, $from, $to, $required, $user);

            if (! $allowCarryOver && $segments[0]['day'] !== end($segments)['day']) {
                // Rolls the transaction back; the planner may send the same change again with the permission.
                $this->fail('allow_carry_over', $this->carryOverWarning($calendar, $slot, $machine, $segments));
            }

            return $slot;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Take a step off the board. Its changes stay in the audit.
     *
     * @throws ValidationException
     */
    public function remove(WorkOrderStep $step, User $user): void
    {
        $order = $step->workOrder;

        DB::transaction(function () use ($order, $step, $user): void {
            $order = $this->workOrders->lock($order)->load([...WorkOrder::FLOW_RELATIONS, 'steps.scheduleSlot']);
            $step = $order->steps->find($step->id);
            $slot = $step->scheduleSlot;

            if ($slot === null) {
                $this->fail('step', 'This step is not scheduled.');
            }

            $flow = new ProductionFlow($order);
            $next = $this->nextScheduled($flow, $step);

            if ($slot->isValid() && $next !== null && $flow->stepStatus($step) !== StepStatus::Done) {
                $this->fail('step', "{$next->process_name} is scheduled after this step. Remove {$next->process_name} first.");
            }

            $this->log($step, 'removed', $slot->machine_id, $slot, null, null, null, $user);
            $slot->delete();
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Change shifts, exceptions or machines, and move every job that no longer fits to the
     * "affected" list, in one transaction. Jobs are never moved to another time or machine.
     *
     * @param  int|null  $machineId  Null when the change concerns all machines.
     * @return int Number of jobs that were affected.
     */
    public function changeResources(Closure $change, ?int $machineId, User $user): int
    {
        return DB::transaction(function () use ($change, $machineId, $user): int {
            // Nobody can place a job while the calendar changes.
            Machine::when($machineId, fn ($query) => $query->whereKey($machineId))->orderBy('id')->lockForUpdate()->get(['id']);
            $change();
            $calendar = WorkingCalendar::current();
            $affected = 0;

            $slots = ScheduleSlot::occupying()
                ->with(['machine.machineType', 'step.workOrder' => fn ($query) => $query->with(WorkOrder::FLOW_RELATIONS)])
                ->when($machineId, fn ($query) => $query->where('machine_id', $machineId))
                ->where('end_at', '>', now())
                ->orderBy('start_at')
                ->get();

            foreach ($slots as $slot) {
                $reason = $this->problemOf($slot, $calendar);

                if ($reason !== null && (new ProductionFlow($slot->step->workOrder))->stepStatus($slot->step) !== StepStatus::Done) {
                    $slot->update(['status' => ScheduleStatus::Affected, 'affected_reason' => mb_substr($reason, 0, 255), 'updated_by' => $user->id]);
                    $this->log($slot->step, 'affected', $slot->machine_id, $slot, $slot->start_at, $slot->end_at, $slot->affected_reason, $user);
                    $affected++;
                }
            }

            return $affected;
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Why a scheduled job can no longer run as planned.
     */
    private function problemOf(ScheduleSlot $slot, WorkingCalendar $calendar): ?string
    {
        $machine = $slot->machine;
        $segments = $calendar->segments(WorkingCalendar::minute($slot->start_at), WorkingCalendar::minute($slot->end_at));
        $block = $calendar->blockIn($machine->id, $segments);
        $workingMinutes = array_sum(array_map(fn (array $segment): int => $segment['end'] - $segment['start'], $segments));
        $holiday = $calendar->holidays->first(fn ($holiday): bool => $holiday->start_at < $slot->end_at && $holiday->end_at > $slot->start_at);

        return match (true) {
            ! $machine->isActive() => 'The machine is inactive.',
            $machine->availability !== MachineAvailability::Available => "The machine is set to {$machine->availability->label()}.",
            ! $slot->step->accepts($machine) => 'The machine no longer belongs to the machine group of this step.',
            $block !== null => "Machine unavailable from {$block->start_at->format(self::TIME_FORMAT)} to {$block->end_at->format(self::TIME_FORMAT)}: {$block->name}",
            bccomp((string) $workingMinutes, $slot->required_minutes, 4) >= 0 => null,
            $holiday !== null => "Holiday on {$holiday->start_at->format('d M Y')}: {$holiday->name}",
            default => 'The working hours changed.',
        };
    }

    /**
     * @throws ValidationException
     */
    private function ensureMachineSuits(WorkOrderStep $step, Machine $machine): void
    {
        if (! $machine->isActive()) {
            $this->fail('machine_id', "{$machine->label()} is inactive and cannot receive jobs.");
        }

        if ($machine->availability !== MachineAvailability::Available) {
            $this->fail('machine_id', "{$machine->label()} is set to {$machine->availability->label()} and cannot receive jobs.");
        }

        if (! $step->accepts($machine)) {
            $needed = $machine->machineType->machine_group_id === $step->machine_group_id && $step->machine_type_name !== null ? $step->machine_type_name : $step->machine_group_name;
            $this->fail('machine_id', "{$step->process_name} needs a machine of \"{$needed}\". {$machine->label()} is a {$machine->machineType->name} in {$machine->machineType->machineGroup->name}.");
        }
    }

    /**
     * Start and end in minutes. The end follows from the required minutes and the working hours.
     *
     * @return array{int, int}
     *
     * @throws ValidationException
     */
    private function workingTime(WorkingCalendar $calendar, CarbonImmutable $start, ?CarbonImmutable $end, string $required): array
    {
        $minutes = (int) bcadd($required, '0.9999', 0);

        if ($minutes === 0) {
            $this->fail('step', 'This step has no setup or run time, so it cannot be scheduled.');
        }

        $from = WorkingCalendar::minute($start);
        $closed = $calendar->closedReason($from);

        if ($closed !== null) {
            $this->fail('start_at', $closed);
        }

        $earliestEnd = $calendar->finish($from, $minutes) ?? $this->fail('start_at', 'There is not enough working time after this start.');

        if ($end === null) {
            return [$from, $earliestEnd];
        }

        $to = WorkingCalendar::minute($end);

        if ($to < $earliestEnd) {
            $this->fail('end_at', 'This step needs '.Decimal::trim($required).' minutes, so it cannot end before '.WorkingCalendar::time($earliestEnd)->format(self::TIME_FORMAT).'.');
        }

        // The last minute must be working time; the end itself may be the end of a shift.
        $closed = $calendar->closedReason($to - 1);

        if ($closed !== null) {
            $this->fail('end_at', $closed);
        }

        return [$from, $to];
    }

    /**
     * @throws ValidationException
     */
    private function ensureStepOrder(ProductionFlow $flow, WorkOrderStep $step, int $from, int $to): void
    {
        $previous = $flow->previous($step);

        if ($previous !== null && $flow->stepStatus($previous) !== StepStatus::Done) {
            $slot = $previous->scheduleSlot;

            if (! $slot?->isValid()) {
                $this->fail('step', "Schedule {$previous->process_name} first: {$step->process_name} can only start after it.");
            }

            if (WorkingCalendar::minute($slot->end_at) > $from) {
                $this->fail('start_at', "{$step->process_name} cannot start before {$previous->process_name} ends on {$slot->end_at->format(self::TIME_FORMAT)}.");
            }
        }

        $next = $this->nextScheduled($flow, $step);

        if ($next !== null && WorkingCalendar::minute($next->scheduleSlot->start_at) < $to) {
            $this->fail('start_at', "{$step->process_name} would run from {$this->span($from, $to)}, but {$next->process_name} already starts on {$next->scheduleSlot->start_at->format(self::TIME_FORMAT)}. Move or remove {$next->process_name} first.");
        }
    }

    private function nextScheduled(ProductionFlow $flow, WorkOrderStep $step): ?WorkOrderStep
    {
        return $flow->steps->first(fn (WorkOrderStep $other): bool => $other->step_number > $step->step_number && $other->scheduleSlot?->isValid());
    }

    /**
     * @throws ValidationException
     */
    private function ensureMachineIsFree(WorkOrderStep $step, Machine $machine, int $from, int $to): void
    {
        $other = ScheduleSlot::occupying()
            ->with('step.workOrder')
            ->where('machine_id', $machine->id)
            ->where('work_order_step_id', '!=', $step->id)
            ->during(WorkingCalendar::time($from), WorkingCalendar::time($to))
            ->orderBy('start_at')
            ->first();

        if ($other !== null) {
            $this->fail('start_at', "{$machine->label()} is busy from {$other->start_at->format(self::TIME_FORMAT)} to {$other->end_at->format(self::TIME_FORMAT)} with {$other->step->process_name} of {$other->step->workOrder->number()}. This job would run from {$this->span($from, $to)}.");
        }
    }

    private function save(WorkOrderStep $step, Machine $machine, int $from, int $to, string $required, User $user): ScheduleSlot
    {
        [$start, $end] = [WorkingCalendar::time($from), WorkingCalendar::time($to)];
        $slot = $step->scheduleSlot ?? new ScheduleSlot(['work_order_step_id' => $step->id, 'created_by' => $user->id]);

        if (! $slot->exists || ! $slot->isValid() || $slot->machine_id !== $machine->id || ! $slot->start_at->equalTo($start) || ! $slot->end_at->equalTo($end)) {
            $this->log($step, $slot->exists ? 'moved' : 'scheduled', $machine->id, $slot, $start, $end, null, $user);
        }

        $slot->fill(['machine_id' => $machine->id, 'start_at' => $start, 'end_at' => $end, 'required_minutes' => $required, 'status' => ScheduleStatus::Scheduled, 'affected_reason' => null, 'updated_by' => $user->id])->save();

        return $slot->setRelation('machine', $machine);
    }

    /**
     * @param  ScheduleSlot  $before  The slot as it was; not saved yet for a first placement.
     */
    private function log(WorkOrderStep $step, string $action, int $machineId, ScheduleSlot $before, ?CarbonImmutable $start, ?CarbonImmutable $end, ?string $reason, User $user): void
    {
        ScheduleChange::create([
            'work_order_id' => $step->work_order_id,
            'work_order_step_id' => $step->id,
            'action' => $action,
            'machine_id' => $machineId,
            'previous_machine_id' => $before->machine_id,
            'previous_start_at' => $before->start_at,
            'new_start_at' => $start,
            'previous_end_at' => $before->end_at,
            'new_end_at' => $end,
            'reason' => $reason,
            'changed_by' => $user->id,
        ]);
    }

    /**
     * @param  list<array{start: int, end: int, day: string}>  $segments
     */
    private function carryOverWarning(WorkingCalendar $calendar, ScheduleSlot $slot, Machine $machine, array $segments): string
    {
        $day = CarbonImmutable::parse($segments[0]['day']);
        $load = $this->load->ofDay($calendar, $machine, $day);
        $figures = "{$machine->label()} would have {$load['percentLabel']} load on {$day->format('d M Y')}: ".Decimal::trim($load['required'])." of {$load['available']} minutes.";

        return "{$figures} The job does not fit in this working day. It would continue on the next one and end on {$slot->end_at->format(self::TIME_FORMAT)}.";
    }

    private function span(int $from, int $to): string
    {
        return WorkingCalendar::time($from)->format(self::TIME_FORMAT).' to '.WorkingCalendar::time($to)->format(self::TIME_FORMAT);
    }

    /**
     * @throws ValidationException
     */
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
