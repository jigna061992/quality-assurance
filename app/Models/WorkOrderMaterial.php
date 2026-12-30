<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Copy of a BOM line with its requirement for the planned quantity.
 */
#[Fillable(['item_id', 'step_number', 'quantity_per_base', 'base_quantity', 'wastage_percent', 'unit', 'required_quantity', 'stock_quantity', 'created_by', 'updated_by'])]
class WorkOrderMaterial extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'step_number' => 'integer',
            'quantity_per_base' => 'decimal:6',
            'base_quantity' => 'decimal:6',
            'wastage_percent' => 'decimal:4',
            'required_quantity' => 'decimal:6',
            'stock_quantity' => 'decimal:6',
        ];
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
