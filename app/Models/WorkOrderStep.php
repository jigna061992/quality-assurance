<?php

namespace App\Models;

use App\Models\Concerns\BelongsToIndustryOfParent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Copy of a routing step, with the machine and operator assigned to it.
 */
#[Fillable(['step_number', 'process_id', 'process_name', 'machine_group_id', 'machine_group_name', 'machine_type_id', 'machine_type_name', 'setup_minutes', 'run_minutes_per_piece', 'batch_minutes', 'inspection_required', 'operation_description', 'machine_id', 'operator_id', 'created_by', 'updated_by'])]
class WorkOrderStep extends Model
{
    use BelongsToIndustryOfParent;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step_number' => 'integer',
            'setup_minutes' => 'decimal:4',
            'run_minutes_per_piece' => 'decimal:4',
            'batch_minutes' => 'decimal:4',
            'inspection_required' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * @return BelongsTo<Machine, $this>
     */
    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }

    /**
     * @return HasMany<ProductionEntry, $this>
     */
    public function productionEntries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    /**
     * @return HasOne<ScheduleSlot, $this>
     */
    public function scheduleSlot(): HasOne
    {
        return $this->hasOne(ScheduleSlot::class);
    }

    /**
     * Supervisors record progress on every step, operators only on their own.
     */
    public function canBeRecordedBy(User $user): bool
    {
        return $user->can('work_orders.manage_progress')
            || ($user->can('work_orders.record_progress') && $this->operator_id === $user->id);
    }

    /**
     * An active machine of the group, and of the type if the routing names one.
     */
    public function accepts(Machine $machine): bool
    {
        return $machine->isActive()
            && ($this->machine_group_id === null || $machine->machineType->machine_group_id === $this->machine_group_id)
            && ($this->machine_type_id === null || $machine->machine_type_id === $this->machine_type_id);
    }

    public function label(): string
    {
        return "{$this->step_number}. {$this->process_name}";
    }

    protected static function industryParent(): string
    {
        return 'workOrder';
    }
}
