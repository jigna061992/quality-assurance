<?php

namespace App\Models;

use Database\Factories\BomItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['item_id', 'quantity', 'unit', 'wastage_percent', 'routing_step_id', 'created_by', 'updated_by'])]
class BomItem extends Model
{
    /** @use HasFactory<BomItemFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'routing_step_id' => 'integer',
            'quantity' => 'decimal:6',
            'wastage_percent' => 'decimal:4',
        ];
    }

    /**
     * @return BelongsTo<Bom, $this>
     */
    public function bom(): BelongsTo
    {
        return $this->belongsTo(Bom::class);
    }

    /**
     * The material or subassembly consumed by this line.
     *
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<RoutingStep, $this>
     */
    public function routingStep(): BelongsTo
    {
        return $this->belongsTo(RoutingStep::class);
    }
}
