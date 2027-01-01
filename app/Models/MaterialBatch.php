<?php

namespace App\Models;

use App\Enums\BatchStatus;
use App\Models\Concerns\BelongsToIndustry;
use Database\Factories\MaterialBatchFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Quantities and quality status are deliberately not fillable: only MaterialStockService may
 * change them, because every change needs a stock entry.
 */
#[Fillable(['item_id', 'material_request_id', 'batch_number', 'received_date', 'expiry_date', 'supplier_name', 'purchase_reference', 'created_by', 'updated_by'])]
class MaterialBatch extends Model
{
    /** @use HasFactory<MaterialBatchFactory> */
    use BelongsToIndustry, HasFactory;

    public const EXPIRY_WARNING_DAYS = 30;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'received_quantity' => 'decimal:6',
            'available_quantity' => 'decimal:6',
            'received_date' => 'date:Y-m-d',
            'expiry_date' => 'date:Y-m-d',
            'quality_status' => BatchStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<MaterialRequest, $this>
     */
    public function materialRequest(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class);
    }

    /**
     * @return HasMany<StockEntry, $this>
     */
    public function entries(): HasMany
    {
        return $this->hasMany(StockEntry::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Batches that may be issued to production: accepted, not expired and not empty.
     */
    #[Scope]
    protected function usable(Builder $query): Builder
    {
        return $query->where('quality_status', BatchStatus::Accepted)
            ->where('available_quantity', '>', 0)
            ->where(fn (Builder $query) => $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', today()->toDateString()));
    }

    /**
     * First expiry, first out. Batches without an expiry date come last, oldest receipt first.
     */
    #[Scope]
    protected function firstExpiryFirst(Builder $query): Builder
    {
        return $query->orderByRaw('case when expiry_date is null then 1 else 0 end')
            ->orderBy('expiry_date')
            ->orderBy('received_date')
            ->orderBy('id');
    }

    /**
     * Batches whose status today is the given one, taking the expiry date into account.
     */
    #[Scope]
    protected function withCurrentStatus(Builder $query, BatchStatus $status): Builder
    {
        $today = today()->toDateString();
        $dated = [BatchStatus::Pending, BatchStatus::Accepted];

        return match (true) {
            $status === BatchStatus::Expired => $query->where(fn (Builder $query) => $query
                ->where('quality_status', $status)
                ->orWhere(fn (Builder $query) => $query->whereIn('quality_status', $dated)->where('expiry_date', '<', $today))),
            in_array($status, $dated, true) => $query->where('quality_status', $status)
                ->where(fn (Builder $query) => $query->whereNull('expiry_date')->orWhere('expiry_date', '>=', $today)),
            default => $query->where('quality_status', $status),
        };
    }

    public function isPastExpiry(): bool
    {
        return $this->expiry_date !== null && $this->expiry_date->isBefore(today());
    }

    /**
     * The status that counts today: a pending or accepted batch expires by itself.
     */
    public function currentStatus(): BatchStatus
    {
        return $this->isPastExpiry() && in_array($this->quality_status, [BatchStatus::Pending, BatchStatus::Accepted], true)
            ? BatchStatus::Expired
            : $this->quality_status;
    }

    public function isUsable(): bool
    {
        return $this->currentStatus() === BatchStatus::Accepted;
    }

    public function expiryWarning(): ?string
    {
        if ($this->expiry_date === null) {
            return null;
        }

        $days = (int) today()->diffInDays($this->expiry_date);

        return match (true) {
            $days < 0 => 'Expired',
            $days === 0 => 'Expires today',
            $days <= self::EXPIRY_WARNING_DAYS => "Expires in {$days} ".($days === 1 ? 'day' : 'days'),
            default => null,
        };
    }
}
