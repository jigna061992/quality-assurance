<?php

namespace App\Models;

use App\Enums\InspectionStatus;
use App\Enums\LotInspectionStatus;
use App\Models\Concerns\BelongsToIndustryOfParent;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Pieces of one work order made from the same raw material batches.
 */
#[Fillable(['item_id', 'lot_number', 'batch_key', 'quantity', 'production_date', 'created_by', 'updated_by'])]
class FinishedLot extends Model
{
    use BelongsToIndustryOfParent;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'production_date' => 'date:Y-m-d',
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
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Entries of the last step whose accepted pieces belong to this lot, reworked pieces included.
     *
     * @return HasMany<ProductionEntry, $this>
     */
    public function productionEntries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class);
    }

    /**
     * @return HasMany<LotMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(LotMaterial::class);
    }

    /**
     * Inspections that count: neither waiting for approval, nor refused, nor corrected.
     *
     * @return HasMany<Inspection, $this>
     */
    public function inspections(): HasMany
    {
        return $this->hasMany(Inspection::class)->where('status', InspectionStatus::Completed)->orderBy('id');
    }

    /**
     * Every submitted inspection.
     *
     * @return HasMany<Inspection, $this>
     */
    public function inspectionHistory(): HasMany
    {
        return $this->hasMany(Inspection::class)->orderBy('id');
    }

    /**
     * The result that a Quality Manager still has to decide on; at most one per lot.
     *
     * @return HasOne<Inspection, $this>
     */
    public function undecidedInspection(): HasOne
    {
        return $this->hasOne(Inspection::class)->where('status', InspectionStatus::AwaitingApproval);
    }

    /**
     * Lots with pieces that were finished but not inspected.
     */
    #[Scope]
    protected function awaitingInspection(Builder $query): Builder
    {
        return $query->whereRaw('(select coalesce(sum(accepted_quantity), 0) from production_entries where production_entries.finished_lot_id = finished_lots.id)'
            .' > (select coalesce(sum(inspected_quantity), 0) from inspections where inspections.finished_lot_id = finished_lots.id and inspections.status = ?)', [InspectionStatus::Completed->value]);
    }

    /**
     * Pieces that left the last step and wait for their inspection.
     */
    public function pendingQuantity(): string
    {
        return bcsub($this->sum($this->productionEntries, 'accepted_quantity'), $this->inspected('inspected_quantity'), 6);
    }

    /**
     * For a lot with pending pieces.
     */
    public function inspectionStatus(): LotInspectionStatus
    {
        return match (true) {
            $this->undecidedInspection !== null => LotInspectionStatus::AwaitingApproval,
            $this->inspections->isNotEmpty() => LotInspectionStatus::InspectAgain,
            default => LotInspectionStatus::Pending,
        };
    }

    /**
     * @param  'inspected_quantity'|'accepted_quantity'|'rework_quantity'|'rejected_quantity'  $column
     */
    public function inspected(string $column): string
    {
        return $this->sum($this->inspections, $column);
    }

    /**
     * Unique in the store, where lots of different work orders lie side by side.
     */
    public function stockNumber(): string
    {
        return "{$this->workOrder->number()}-{$this->lot_number}";
    }

    /**
     * @param  iterable<Model>  $records
     */
    private function sum(iterable $records, string $column): string
    {
        return collect($records)->reduce(fn (string $sum, Model $record): string => bcadd($sum, $record->{$column}, 6), '0');
    }

    protected static function industryParent(): string
    {
        return 'workOrder';
    }
}
