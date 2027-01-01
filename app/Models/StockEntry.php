<?php

namespace App\Models;

use App\Enums\StockEntryType;
use App\Models\Concerns\BelongsToIndustry;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of the stock ledger. Written only by MaterialStockService and never changed afterwards.
 */
#[Fillable(['item_id', 'work_order_id', 'inspection_id', 'type', 'quantity', 'balance_after', 'requested_quantity', 'reference', 'notes', 'entry_date', 'submission_key', 'created_by'])]
class StockEntry extends Model
{
    use BelongsToIndustry;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockEntryType::class,
            'quantity' => 'decimal:6',
            'balance_after' => 'decimal:6',
            'requested_quantity' => 'decimal:6',
            'entry_date' => 'date:Y-m-d',
        ];
    }

    /**
     * Quantity in the batch before this entry.
     */
    public function previousBalance(): string
    {
        return bcsub($this->balance_after, $this->quantity, 6);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<MaterialBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(MaterialBatch::class, 'material_batch_id');
    }

    /**
     * Finished goods only: the inspection that accepted them.
     *
     * @return BelongsTo<Inspection, $this>
     */
    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
