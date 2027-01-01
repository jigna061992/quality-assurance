<?php

namespace App\Models;

use App\Enums\ScheduleStatus;
use App\Enums\WorkOrderStatus;
use App\Models\Concerns\BelongsToIndustryOfParent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Machine and time of one work order step. Only ScheduleService writes it, because every change
 * needs a ScheduleChange. Work pauses outside the working hours between start and end.
 */
#[Fillable(['work_order_step_id', 'machine_id', 'start_at', 'end_at', 'required_minutes', 'status', 'affected_reason', 'created_by', 'updated_by'])]
class ScheduleSlot extends Model
{
    use BelongsToIndustryOfParent;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_at' => 'immutable_datetime',
            'end_at' => 'immutable_datetime',
            'required_minutes' => 'decimal:4',
            'status' => ScheduleStatus::class,
        ];
    }

    /**
     * @return BelongsTo<WorkOrderStep, $this>
     */
    public function step(): BelongsTo
    {
        return $this->belongsTo(WorkOrderStep::class, 'work_order_step_id');
    }

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * Valid slots that keep their machine busy. A cancelled order no longer needs its machines.
     */
    #[Scope]
    protected function occupying(Builder $query): Builder
    {
        return $query->where('status', ScheduleStatus::Scheduled)
            ->whereHas('step.workOrder', fn (Builder $query) => $query->where('status', '!=', WorkOrderStatus::Cancelled));
    }

    /**
     * Slots that share time with the period. Touching ends do not count.
     */
    #[Scope]
    protected function during(Builder $query, \DateTimeInterface $start, \DateTimeInterface $end): Builder
    {
        return $query->where('start_at', '<', $end)->where('end_at', '>', $start);
    }

    public function isValid(): bool
    {
        return $this->status === ScheduleStatus::Scheduled;
    }

    protected static function industryParent(): string
    {
        return 'step';
    }
}
