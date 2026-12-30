<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Raw material batch used by a finished lot, or by pieces rejected in production (no lot).
 */
#[Fillable(['production_entry_id', 'finished_lot_id', 'item_id', 'material_batch_id', 'quantity', 'created_by'])]
class LotMaterial extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:6'];
    }

    /**
     * @return BelongsTo<FinishedLot, $this>
     */
    public function finishedLot(): BelongsTo
    {
        return $this->belongsTo(FinishedLot::class);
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
}
