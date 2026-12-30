<?php

namespace App\Support;

use App\Enums\RecordStatus;
use App\Models\CalendarException;
use App\Models\Shift;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Working time of the factory and its machines, from the active shifts, holidays and machine
 * unavailability. Times are factory wall-clock times; inside this class they are whole minutes.
 *
 * A window is a period without interruption. Its "day" is the day its shift starts, so the hours
 * of a night shift after midnight belong to the day before.
 *
 * @phpstan-type Window array{start: int, end: int, day: string}
 */
final class WorkingCalendar
{
    /** How far a job may stretch before it is refused. */
    private const HORIZON_DAYS = 120;

    /** @var Collection<string, CalendarException> Keyed by date. */
    public readonly Collection $holidays;

    /** @var array<string, list<Window>> */
    private array $windowsPerDay = [];

    /** @var Collection<int|string, Collection<int, CalendarException>> Unavailability keyed by machine id. */
    private Collection $blocks;

    /**
     * @param  Collection<int, Shift>  $shifts
     * @param  Collection<int, CalendarException>  $exceptions
     */
    public function __construct(private Collection $shifts, Collection $exceptions)
    {
        [$holidays, $blocks] = $exceptions->partition(fn (CalendarException $exception): bool => $exception->isHoliday());
        $this->holidays = $holidays->keyBy(fn (CalendarException $holiday): string => $holiday->start_at->toDateString());
        $this->blocks = $blocks->sortBy('start_at')->groupBy('machine_id');
    }

    public static function current(): self
    {
        return new self(Shift::where('status', RecordStatus::Active)->get(), CalendarException::all());
    }

    public static function minute(CarbonInterface $time): int
    {
        return intdiv($time->getTimestamp(), 60);
    }

    public static function time(int $minute): CarbonImmutable
    {
        return CarbonImmutable::createFromTimestamp($minute * 60, date_default_timezone_get());
    }

    public function hasShifts(): bool
    {
        return $this->shifts->isNotEmpty();
    }

    /**
     * First and last working hour of a day, 0 and 24 when a shift passes midnight.
     *
     * @return array{int, int}
     */
    public function hours(): array
    {
        $periods = $this->shifts->flatMap(fn (Shift $shift): array => $shift->periods());

        if ($periods->isEmpty()) {
            return [8, 18];
        }

        $last = $periods->max(1);

        return $last > 1440 ? [0, 24] : [intdiv($periods->min(0), 60), (int) ceil($last / 60)];
    }

    /**
     * Working windows that touch the period, without machine unavailability.
     *
     * @return list<Window>
     */
    public function windows(int $from, int $to): array
    {
        $windows = [];
        $previousEnd = 0;

        for ($day = self::time($from)->startOfDay()->subDay(); self::minute($day) < $to; $day = $day->addDay()) {
            foreach ($this->windowsOf($day) as $window) {
                // Overlapping shifts share the machines, so their common time counts once.
                $window['start'] = max($window['start'], $previousEnd);

                if ($window['end'] > $window['start']) {
                    $previousEnd = $window['end'];
                    $windows[] = $window;
                }
            }
        }

        return array_values(array_filter($windows, fn (array $window): bool => $window['end'] > $from && $window['start'] < $to));
    }

    /**
     * The working part of a period.
     *
     * @return list<Window>
     */
    public function segments(int $from, int $to): array
    {
        return array_map(
            fn (array $window): array => [...$window, 'start' => max($window['start'], $from), 'end' => min($window['end'], $to)],
            $this->windows($from, $to),
        );
    }

    /**
     * End of a job that starts at the given minute. Null without enough working time ahead.
     */
    public function finish(int $start, int $minutes): ?int
    {
        // A few weeks at a time, because most jobs end soon.
        for ($days = 7; $days <= self::HORIZON_DAYS; $days *= 2) {
            $left = $minutes;

            foreach ($this->segments($start, $start + $days * 1440) as $segment) {
                $length = $segment['end'] - $segment['start'];

                if ($left <= $length) {
                    return $segment['start'] + $left;
                }

                $left -= $length;
            }
        }

        return null;
    }

    /**
     * Why no job can run at this minute. Null inside working time.
     */
    public function closedReason(int $minute): ?string
    {
        $time = self::time($minute);
        $holiday = $this->holidays->get($time->toDateString());

        return match (true) {
            $holiday !== null => "{$time->format('d M Y')} is a holiday: {$holiday->name}.",
            ! $this->hasShifts() => 'No active shift is defined. Add one in the Production Calendar.',
            $this->windows($minute, $minute + 1) === [] => "{$time->format('D d M Y H:i')} is outside the working shifts, or during a break.",
            default => null,
        };
    }

    /**
     * Unavailability of the machine that takes away working time of the segments.
     *
     * @param  list<Window>  $segments
     */
    public function blockIn(int $machineId, array $segments): ?CalendarException
    {
        return $this->blocksOf($machineId)->first(fn (CalendarException $block): bool => collect($segments)
            ->contains(fn (array $segment): bool => self::minute($block->start_at) < $segment['end'] && self::minute($block->end_at) > $segment['start']));
    }

    /**
     * @return Collection<int, CalendarException>
     */
    public function blocksOf(int $machineId): Collection
    {
        return $this->blocks->get($machineId, collect());
    }

    /**
     * Shift minutes of the day, less breaks, holidays and the machine's unavailability.
     */
    public function availableMinutes(CarbonInterface $day, int $machineId): int
    {
        $start = self::minute($day->toImmutable()->startOfDay());
        $windows = array_filter($this->windows($start, $start + 2880), fn (array $window): bool => $window['day'] === $day->toDateString());

        return array_sum(array_map(fn (array $window): int => $this->freeMinutes($window, $machineId), $windows));
    }

    /**
     * @param  Window  $window
     */
    private function freeMinutes(array $window, int $machineId): int
    {
        $free = 0;
        $position = $window['start'];

        // Blocks are sorted by start and may overlap each other.
        foreach ($this->blocksOf($machineId) as $block) {
            $blockStart = min(max(self::minute($block->start_at), $position), $window['end']);
            $free += $blockStart - $position;
            $position = min(max(self::minute($block->end_at), $blockStart), $window['end']);
        }

        return $free + $window['end'] - $position;
    }

    /**
     * @return list<Window>
     */
    private function windowsOf(CarbonImmutable $day): array
    {
        $date = $day->toDateString();

        return $this->windowsPerDay[$date] ??= $this->buildWindows($day, $date);
    }

    /**
     * @return list<Window>
     */
    private function buildWindows(CarbonImmutable $day, string $date): array
    {
        if ($this->holidays->has($date)) {
            return [];
        }

        $midnight = self::minute($day);
        // A night shift stops at midnight before a holiday.
        $latestEnd = $this->holidays->has($day->addDay()->toDateString()) ? 1440 : 2880;

        return $this->shifts
            ->filter(fn (Shift $shift): bool => in_array($day->dayOfWeekIso, $shift->working_days, true))
            ->flatMap(fn (Shift $shift): array => $shift->periods())
            ->map(fn (array $period): array => ['start' => $midnight + $period[0], 'end' => $midnight + min($period[1], $latestEnd), 'day' => $date])
            ->sortBy('start')
            ->values()
            ->all();
    }
}
