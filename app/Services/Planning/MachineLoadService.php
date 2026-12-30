<?php

namespace App\Services\Planning;

use App\Enums\LoadStatus;
use App\Models\Machine;
use App\Models\ScheduleSlot;
use App\Support\Decimal;
use App\Support\WorkingCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Load % = required minutes ÷ available minutes × 100, per machine and working day.
 *
 * A job counts with all its required minutes on the day it starts, so 555 minutes on a day of 480
 * give 115.6%. What does not fit there is carried over: it counts again as required on the
 * following days, until it is worked off.
 *
 * @phpstan-type Job array{slot: ScheduleSlot, minutes: string, isCarriedOver: bool}
 * @phpstan-type DayLoad array{available: int, required: string, percentLabel: string, status: ?LoadStatus, jobs: list<Job>}
 */
class MachineLoadService
{
    /**
     * @param  Collection<int, Machine>  $machines
     * @param  list<CarbonImmutable>  $days
     * @return array<int, array<string, DayLoad>> Machine id => date => load
     */
    public function forDays(WorkingCalendar $calendar, Collection $machines, array $days): array
    {
        $slots = ScheduleSlot::occupying()
            ->with('step.workOrder.product')
            ->whereIn('machine_id', $machines->modelKeys())
            // Hours after midnight belong to the night shift of the day before.
            ->during($days[0], end($days)->addDays(2))
            ->orderBy('start_at')
            ->get();
        $jobs = $this->jobsPerDay($calendar, $slots);

        return $machines->mapWithKeys(fn (Machine $machine): array => [
            $machine->id => collect($days)->mapWithKeys(fn (CarbonImmutable $day): array => [
                $day->toDateString() => $this->load($calendar->availableMinutes($day, $machine->id), $jobs[$machine->id][$day->toDateString()] ?? []),
            ])->all(),
        ])->all();
    }

    /**
     * @return DayLoad
     */
    public function ofDay(WorkingCalendar $calendar, Machine $machine, CarbonImmutable $day): array
    {
        return $this->forDays($calendar, $machine->newCollection([$machine]), [$day])[$machine->id][$day->toDateString()];
    }

    /**
     * @param  Collection<int, ScheduleSlot>  $slots
     * @return array<int, array<string, list<Job>>>
     */
    private function jobsPerDay(WorkingCalendar $calendar, Collection $slots): array
    {
        $jobs = [];

        foreach ($slots as $slot) {
            $minutesPerDay = [];

            foreach ($calendar->segments(WorkingCalendar::minute($slot->start_at), WorkingCalendar::minute($slot->end_at)) as $segment) {
                $minutesPerDay[$segment['day']] = ($minutesPerDay[$segment['day']] ?? 0) + $segment['end'] - $segment['start'];
            }

            $left = $slot->required_minutes;
            $isCarriedOver = false;

            foreach ($minutesPerDay as $day => $minutes) {
                if (bccomp($left, '0', 4) > 0) {
                    $jobs[$slot->machine_id][$day][] = ['slot' => $slot, 'minutes' => $left, 'isCarriedOver' => $isCarriedOver];
                }

                $left = bcsub($left, (string) $minutes, 4);
                $isCarriedOver = true;
            }
        }

        return $jobs;
    }

    /**
     * @param  list<Job>  $jobs
     * @return DayLoad
     */
    private function load(int $available, array $jobs): array
    {
        $required = array_reduce($jobs, fn (string $sum, array $job): string => bcadd($sum, $job['minutes'], 4), '0');
        $hasWork = bccomp($required, '0', 4) > 0;

        if ($available === 0) {
            return ['available' => 0, 'required' => $required, 'percentLabel' => $hasWork ? 'No capacity' : '–', 'status' => $hasWork ? LoadStatus::Over : null, 'jobs' => $jobs];
        }

        $percent = bcdiv(Decimal::multiply($required, '100'), (string) $available, 6);

        return ['available' => $available, 'required' => $required, 'percentLabel' => number_format((float) $percent, 1).'%', 'status' => LoadStatus::fromPercent($percent), 'jobs' => $jobs];
    }
}
