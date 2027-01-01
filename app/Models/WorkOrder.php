<?php

namespace App\Models;

use App\Enums\WorkOrderPriority;
use App\Enums\WorkOrderStatus;
use App\Enums\WorkOrderType;
use App\Models\Concerns\BelongsToIndustry;
use Database\Factories\WorkOrderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Status is deliberately not fillable: only WorkOrderService may change it, because every change
 * needs a status log.
 */
#[Fillable(['order_type', 'customer_name', 'customer_order_number', 'product_id', 'bom_id', 'order_quantity', 'extra_quantity', 'planned_quantity', 'unit', 'start_date', 'due_date', 'priority', 'notes', 'custom_values', 'created_by', 'updated_by'])]
class WorkOrder extends Model
{
    /** @use HasFactory<WorkOrderFactory> */
    use BelongsToIndustry, HasFactory;

    /** Relations that ProductionFlow reads. */
    public const FLOW_RELATIONS = ['steps', 'productionEntries', 'lots.productionEntries', 'lots.inspections'];

    protected $attributes = [
        'status' => WorkOrderStatus::Draft->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_type' => WorkOrderType::class,
            'order_quantity' => 'decimal:6',
            'extra_quantity' => 'decimal:6',
            'planned_quantity' => 'decimal:6',
            'start_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'priority' => WorkOrderPriority::class,
            'status' => WorkOrderStatus::class,
            'status_before_hold' => WorkOrderStatus::class,
            'custom_values' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'product_id');
    }

    /**
     * @return BelongsTo<Bom, $this>
     */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }

    /**
     * Copy of the routing, made on release.
     *
     * @return HasMany<WorkOrderStep, $this>
     */
    public function steps(): HasMany
    {
        return $this->hasMany(WorkOrderStep::class)->orderBy('step_number');
    }

    /**
     * Copy of the BOM lines, made on release.
     *
     * @return HasMany<WorkOrderMaterial, $this>
     */
    public function materials(): HasMany
    {
        return $this->hasMany(WorkOrderMaterial::class)->orderBy('id');
    }

    /**
     * @return HasMany<ProductionEntry, $this>
     */
    public function productionEntries(): HasMany
    {
        return $this->hasMany(ProductionEntry::class)->orderBy('id');
    }

    /**
     * @return HasMany<FinishedLot, $this>
     */
    public function lots(): HasMany
    {
        return $this->hasMany(FinishedLot::class)->orderBy('id');
    }

    /**
     * @return HasManyThrough<LotMaterial, ProductionEntry, $this>
     */
    public function consumptions(): HasManyThrough
    {
        return $this->hasManyThrough(LotMaterial::class, ProductionEntry::class);
    }

    /**
     * @return HasMany<StockEntry, $this>
     */
    public function stockEntries(): HasMany
    {
        return $this->hasMany(StockEntry::class);
    }

    /**
     * @return HasMany<WorkOrderStatusLog, $this>
     */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(WorkOrderStatusLog::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Match a work order number (WO-00012), customer, customer order number or product.
     */
    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        return $query->where(fn (Builder $query) => $query
            ->whereLike('customer_name', "%{$term}%")
            ->orWhereLike('customer_order_number', "%{$term}%")
            ->orWhereHas('product', fn (Builder $query) => $query->matching(['search' => $term]))
            ->when(preg_match('/^(?:WO-)?0*(\d{1,15})$/i', trim($term), $matches) === 1, fn (Builder $query) => $query->orWhere('id', (int) ($matches[1] ?? 0))));
    }

    #[Scope]
    protected function late(Builder $query): Builder
    {
        return $query->where('due_date', '<', today()->toDateString())->whereNotIn('status', WorkOrderStatus::FINISHED);
    }

    public function isLate(): bool
    {
        return $this->due_date->isBefore(today()) && ! in_array($this->status, WorkOrderStatus::FINISHED, true);
    }

    public function isDraft(): bool
    {
        return $this->status === WorkOrderStatus::Draft;
    }

    public function isOpenForProduction(): bool
    {
        return in_array($this->status, WorkOrderStatus::OPEN_FOR_PRODUCTION, true);
    }

    public function number(): string
    {
        return 'WO-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }
}
