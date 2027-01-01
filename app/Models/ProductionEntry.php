<?php

namespace App\Models;

use App\Models\Concerns\BelongsToIndustryOfParent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Progress on one step. Written only by ProductionEntryService and never changed afterwards;
 * a mistake is corrected with a reversing entry.
 */
#[Fillable(['work_order_step_id', 'machine_id', 'operator_id', 'started_at', 'ended_at', 'accepted_quantity', 'rework_quantity', 'rejected_quantity', 'rework_step_id', 'rework_lot_id', 'finished_lot_id', 'downtime_reason', 'notes', 'reverses_entry_id', 'submission_key', 'created_by'])]
class ProductionEntry extends Model
{
    use BelongsToIndustryOfParent;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'accepted_quantity' => 'decimal:6',
            'rework_quantity' => 'decimal:6',
            'rejected_quantity' => 'decimal:6',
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
     * @return BelongsTo<WorkOrderStep, $this>
     */
    public function step(): BelongsTo
    {
        return $this->belongsTo(WorkOrderStep::class, 'work_order_step_id');
    }

    /**
     * @return BelongsTo<WorkOrderStep, $this>
     */
    public function reworkStep(): BelongsTo
    {
        return $this->belongsTo(WorkOrderStep::class, 'rework_step_id');
    }

    /**
     * @return BelongsTo<FinishedLot, $this>
     */
    public function reworkLot(): BelongsTo
    {
        return $this->belongsTo(FinishedLot::class, 'rework_lot_id');
    }

    /**
     * @return BelongsTo<FinishedLot, $this>
     */
    public function finishedLot(): BelongsTo
    {
        return $this->belongsTo(FinishedLot::class);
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
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<LotMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(LotMaterial::class);
    }

    /**
     * @return HasOne<self, $this>
     */
    public function reversal(): HasOne
    {
        return $this->hasOne(self::class, 'reverses_entry_id');
    }

    protected static function industryParent(): string
    {
        return 'workOrder';
    }
}
