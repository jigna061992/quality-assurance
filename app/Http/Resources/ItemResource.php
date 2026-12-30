<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
class ItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'code', 'name', 'category', 'unit', 'minimum_stock', 'tracks_expiry', 'description']),
            'label' => $this->label(),
            'type' => $this->type->value,
            'status' => $this->status->value,
        ];
    }
}
