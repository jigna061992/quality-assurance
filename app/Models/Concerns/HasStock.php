<?php

namespace App\Models\Concerns;

use App\Enums\StockEntryType;
use App\Enums\StockStatus;
use App\Models\MaterialBatch;
use App\Models\StockEntry;
use App\Support\Decimal;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Stock levels of an item, in the unit of the item. Every batch counts in exactly one of
 * usable, pending, blocked (blocked or rejected) and expired.
 */
trait HasStock
{
    /** @var list<string> Attributes added by withStockLevels(). */
    private const STOCK_QUANTITIES = ['stock_received', 'stock_on_hand', 'stock_usable', 'stock_pending', 'stock_blocked', 'stock_expired', 'stock_issued'];

    protected function initializeHasStock(): void
    {
        $this->mergeCasts(['stock_batches' => 'integer', ...array_fill_keys(self::STOCK_QUANTITIES, 'decimal:6')]);
    }

    /**
     * @return HasMany<MaterialBatch, $this>
     */
    public function batches(): HasMany
    {
        return $this->hasMany(MaterialBatch::class);
    }

    #[Scope]
    protected function withStockLevels(Builder $query): Builder
    {
        $today = today()->toDateString();
        $sum = fn (string $condition, string $name): string => "sum(case when {$condition} then available_quantity else 0 end) as {$name}";

        $batches = MaterialBatch::query()->toBase()
            ->select('item_id')
            ->selectRaw('count(*) as stock_batches, sum(received_quantity) as stock_received, sum(available_quantity) as stock_on_hand')
            ->selectRaw($sum("quality_status = 'accepted' and (expiry_date is null or expiry_date >= ?)", 'stock_usable'), [$today])
            ->selectRaw($sum("quality_status = 'pending' and (expiry_date is null or expiry_date >= ?)", 'stock_pending'), [$today])
            ->selectRaw($sum("quality_status in ('blocked', 'rejected')", 'stock_blocked'))
            ->selectRaw($sum("quality_status = 'expired' or (quality_status in ('pending', 'accepted') and expiry_date < ?)", 'stock_expired'), [$today])
            ->groupBy('item_id');
        $issues = StockEntry::query()->toBase()
            ->select('item_id')
            ->selectRaw('-sum(quantity) as stock_issued')
            ->whereIn('type', [StockEntryType::Issued, StockEntryType::Returned])
            ->groupBy('item_id');

        $query->select('items.*')
            ->leftJoinSub($batches, 'stock', 'stock.item_id', '=', 'items.id')
            ->leftJoinSub($issues, 'issues', 'issues.item_id', '=', 'items.id');

        foreach (['stock_batches', ...self::STOCK_QUANTITIES] as $column) {
            $query->selectRaw("coalesce({$column}, 0) as {$column}");
        }

        return $query;
    }

    /**
     * Items whose usable stock is zero or below their minimum. Needs withStockLevels().
     */
    #[Scope]
    protected function lowOnStock(Builder $query): Builder
    {
        return $query->whereRaw('(coalesce(stock_usable, 0) <= 0 or coalesce(stock_usable, 0) < items.minimum_stock)');
    }

    /**
     * Some usable stock, but below the minimum. Needs withStockLevels().
     */
    #[Scope]
    protected function belowMinimum(Builder $query): Builder
    {
        return $query->whereRaw('coalesce(stock_usable, 0) > 0 and coalesce(stock_usable, 0) < items.minimum_stock');
    }

    /**
     * No usable stock. Needs withStockLevels().
     */
    #[Scope]
    protected function outOfStock(Builder $query): Builder
    {
        return $query->whereRaw('coalesce(stock_usable, 0) <= 0');
    }

    /**
     * How far the usable stock falls short of a required quantity.
     */
    public function shortageOf(string $requiredQuantity): string
    {
        $shortage = bcsub($requiredQuantity, $this->stock_usable, Decimal::QUANTITY_SCALE);

        return bccomp($shortage, '0', Decimal::QUANTITY_SCALE) > 0 ? $shortage : '0';
    }

    /**
     * Without a required quantity, usable stock is only compared with the minimum level.
     */
    public function stockStatus(string $requiredQuantity = '0'): StockStatus
    {
        $isPositive = fn (string $quantity): bool => bccomp($quantity, '0', Decimal::QUANTITY_SCALE) > 0;

        return match (true) {
            $isPositive($this->stock_usable) => $isPositive($this->shortageOf($requiredQuantity)) || $isPositive($this->shortageOf($this->minimum_stock))
                ? StockStatus::Low
                : StockStatus::Sufficient,
            $isPositive($this->stock_pending), $isPositive($this->stock_blocked) => StockStatus::QualityHold,
            $isPositive($this->stock_expired) => StockStatus::Expired,
            default => StockStatus::None,
        };
    }
}
