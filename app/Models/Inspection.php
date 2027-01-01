<?php

namespace App\Models;

use App\Enums\InspectionStatus;
use App\Models\Concerns\BelongsToIndustryOfParent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Final inspection of the pending pieces of a finished lot. Written only by FinalInspectionService.
 * Quantities and results never change afterwards; only the status does, and only completed
 * inspections count for stock, rework and reports.
 */
#[Fillable(['work_order_id', 'finished_lot_id', 'inspection_plan_id', 'status', 'inspected_quantity', 'accepted_quantity', 'rework_quantity', 'rejected_quantity', 'rework_step_id', 'notes', 'custom_values', 'photo_path', 'corrects_inspection_id', 'correction_reason', 'submission_key', 'inspected_by', 'inspected_at', 'decided_by', 'decided_at', 'decision_reason'])]
class Inspection extends Model
{
    use BelongsToIndustryOfParent;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'inspected_quantity' => 'decimal:6',
            'custom_values' => 'array',
            'accepted_quantity' => 'decimal:6',
            'rework_quantity' => 'decimal:6',
            'rejected_quantity' => 'decimal:6',
            'status' => InspectionStatus::class,
            'inspected_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function completed(Builder $query): Builder
    {
        return $query->where('status', InspectionStatus::Completed);
    }

    #[Scope]
    protected function awaitingApproval(Builder $query): Builder
    {
        return $query->where('status', InspectionStatus::AwaitingApproval);
    }

    public function isAwaitingApproval(): bool
    {
        return $this->status === InspectionStatus::AwaitingApproval;
    }

    public function isCompleted(): bool
    {
        return $this->status === InspectionStatus::Completed;
    }

    public function number(): string
    {
        return 'QI-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * @return BelongsTo<InspectionPlan, $this>
     */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(InspectionPlan::class, 'inspection_plan_id');
    }

    /**
     * @return HasMany<InspectionResult, $this>
     */
    public function results(): HasMany
    {
        return $this->hasMany(InspectionResult::class)->orderBy('line_number')->orderBy('sample_number');
    }

    /**
     * The earlier inspection that this one replaces.
     *
     * @return BelongsTo<self, $this>
     */
    public function corrected(): BelongsTo
    {
        return $this->belongsTo(self::class, 'corrects_inspection_id');
    }

    /**
     * The latest inspection that corrects this one; refused corrections stay visible too.
     *
     * @return HasOne<self, $this>
     */
    public function correction(): HasOne
    {
        return $this->hasOne(self::class, 'corrects_inspection_id')->latestOfMany();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * @return HasMany<StockEntry, $this>
     */
    public function stockEntries(): HasMany
    {
        return $this->hasMany(StockEntry::class);
    }

    /**
     * @return BelongsTo<WorkOrder, $this>
     */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /**
     * @return BelongsTo<FinishedLot, $this>
     */
    public function lot(): BelongsTo
    {
        return $this->belongsTo(FinishedLot::class, 'finished_lot_id');
    }

    /**
     * @return BelongsTo<WorkOrderStep, $this>
     */
    public function reworkStep(): BelongsTo
    {
        return $this->belongsTo(WorkOrderStep::class, 'rework_step_id');
    }

    /**
     * @return HasMany<InspectionDefect, $this>
     */
    public function defects(): HasMany
    {
        return $this->hasMany(InspectionDefect::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }

    protected static function industryParent(): string
    {
        return 'workOrder';
    }
}
