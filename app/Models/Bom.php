<?php

namespace App\Models;

use App\Enums\BomChangeEvent;
use App\Enums\BomStatus;
use App\Models\Concerns\BelongsToIndustry;
use Database\Factories\BomFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Status is deliberately not fillable: only BOMVersionService may change it.
 */
#[Fillable(['product_id', 'version', 'base_quantity', 'unit', 'effective_date', 'description', 'custom_values', 'created_by', 'updated_by'])]
class Bom extends Model
{
    /** @use HasFactory<BomFactory> */
    use BelongsToIndustry, HasFactory;

    protected $attributes = [
        'status' => BomStatus::Draft->value,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => BomStatus::class,
            'base_quantity' => 'decimal:6',
            'effective_date' => 'date:Y-m-d',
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
     * @return HasMany<BomItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(BomItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<RoutingStep, $this>
     */
    public function routingSteps(): HasMany
    {
        return $this->hasMany(RoutingStep::class)->orderBy('step_number');
    }

    /**
     * @return HasMany<BomChangeLog, $this>
     */
    public function changeLogs(): HasMany
    {
        return $this->hasMany(BomChangeLog::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Match a full or partial BOM number (BOM-SB-10-V1), product code or product name.
     */
    #[Scope]
    protected function search(Builder $query, string $term): Builder
    {
        $code = preg_replace('/^BOM-/i', '', $term);
        $version = null;

        if (preg_match('/^(.+)-V(\d{1,9})$/i', $code, $matches)) {
            [, $code, $version] = $matches;
        }

        return $query->where(fn (Builder $query) => $query
            ->whereHas('product', fn (Builder $query) => $query
                ->whereLike('code', "%{$term}%")
                ->orWhereLike('name', "%{$term}%"))
            ->orWhere(fn (Builder $query) => $query
                ->whereHas('product', fn (Builder $query) => $query->whereLike('code', "%{$code}%"))
                ->when($version !== null, fn (Builder $query) => $query->where('version', (int) $version))));
    }

    public function number(): string
    {
        return "BOM-{$this->product->code}-V{$this->version}";
    }

    public function isDraft(): bool
    {
        return $this->status === BomStatus::Draft;
    }

    public function isActive(): bool
    {
        return $this->status === BomStatus::Active;
    }

    public function recordChange(
        BomChangeEvent $event,
        ?User $user,
        ?string $description = null,
        ?string $field = null,
        ?string $oldValue = null,
        ?string $newValue = null,
    ): void {
        $this->changeLogs()->create([
            'changed_by' => $user?->id,
            'event_type' => $event,
            'field_name' => $field,
            'old_value' => $oldValue,
            'new_value' => $newValue,
            'description' => $description,
        ]);
    }

    /**
     * BOM structure as nested nodes. Only the first level is expanded today; the
     * `children` key exists so that subassemblies can be expanded later.
     *
     * @return array{item: Item, quantity: string, unit: string, wastage_percent: ?string, routing_step: ?RoutingStep, bom: ?Bom, children: list<array<string, mixed>>}
     */
    public function toTree(): array
    {
        $this->loadMissing(['product', 'items.item.activeBom', 'items.routingStep']);

        return [
            'item' => $this->product,
            'quantity' => $this->base_quantity,
            'unit' => $this->unit,
            'wastage_percent' => null,
            'routing_step' => null,
            'bom' => $this,
            'children' => $this->items->map(fn (BomItem $line): array => [
                'item' => $line->item,
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'wastage_percent' => $line->wastage_percent,
                'routing_step' => $line->routingStep,
                'bom' => $line->item->activeBom,
                'children' => [],
            ])->values()->all(),
        ];
    }
}
