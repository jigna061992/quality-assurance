<?php

namespace App\Models;

use App\Enums\RecordStatus;
use App\Models\Concerns\BelongsToIndustry;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Working hours of the factory on some weekdays, with one break. An end that is not later than
 * the start is on the next day.
 */
#[Fillable(['name', 'start_time', 'end_time', 'break_start', 'break_end', 'working_days', 'status', 'created_by', 'updated_by'])]
class Shift extends Model
{
    use BelongsToIndustry;

    protected $attributes = [
        'working_days' => '[1,2,3,4,5,6]',
        'status' => RecordStatus::Active->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'working_days' => 'array',
            'status' => RecordStatus::class,
        ];
    }

    /**
     * Working periods in minutes after midnight of the day the shift starts.
     *
     * @return list<array{int, int}>
     */
    public function periods(): array
    {
        $start = self::minutes($this->start_time);
        $end = self::minutes($this->end_time);
        $end += $end <= $start ? 1440 : 0;

        if ($this->break_start === null) {
            return [[$start, $end]];
        }

        $breakStart = self::minutes($this->break_start);
        $breakStart += $breakStart < $start ? 1440 : 0;
        $breakEnd = self::minutes($this->break_end);
        $breakEnd += $breakEnd < $breakStart ? 1440 : 0;

        return [[$start, $breakStart], [$breakEnd, $end]];
    }

    /**
     * Shift minutes less the break.
     */
    public function workingMinutes(): int
    {
        return array_sum(array_map(fn (array $period): int => $period[1] - $period[0], $this->periods()));
    }

    public function workingDayNames(): string
    {
        $monday = Carbon::parse('2024-01-01');

        return collect($this->working_days)->sort()->map(fn (int $day): string => $monday->copy()->addDays($day - 1)->format('D'))->join(', ');
    }

    /**
     * "08:30:00" becomes 510.
     */
    private static function minutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }
}
