<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A node returned by Bom::toTree().
 */
class BomTreeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'item' => $this->resource['item']->only(['id', 'code', 'name']),
            'type' => $this->resource['item']->type->value,
            'quantity' => $this->resource['quantity'],
            'unit' => $this->resource['unit'],
            'wastage_percent' => $this->resource['wastage_percent'],
            'step_number' => $this->resource['routing_step']?->step_number,
            'bom_id' => $this->resource['bom']?->id,
            'children' => self::collection($this->resource['children']),
        ];
    }
}
