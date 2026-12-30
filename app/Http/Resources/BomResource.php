<?php

namespace App\Http\Resources;

use App\Models\Bom;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Bom
 */
class BomResource extends JsonResource
{
    /**
     * Quantities are strings so that clients do not lose precision.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number(),
            'product' => $this->product->only(['id', 'code', 'name']),
            'version' => $this->version,
            'status' => $this->status->value,
            'base_quantity' => $this->base_quantity,
            'unit' => $this->unit,
            'effective_date' => $this->effective_date->format('Y-m-d'),
            'description' => $this->description,
            'materials' => $this->whenLoaded('items', fn () => $this->items->map(fn ($line): array => [
                'id' => $line->id,
                'item' => $line->item->only(['id', 'code', 'name']),
                'quantity' => $line->quantity,
                'unit' => $line->unit,
                'wastage_percent' => $line->wastage_percent,
                'step_number' => $line->routingStep?->step_number,
            ])),
            'routing_steps' => $this->whenLoaded('routingSteps', fn () => $this->routingSteps->map(fn ($step): array => [
                'id' => $step->id,
                'step_number' => $step->step_number,
                'process_name' => $step->process_name,
                'process_id' => $step->process_id,
                'machine_group' => $step->machineGroup->only(['id', 'code', 'name']),
                'machine_type' => $step->machineType?->only(['id', 'code', 'name']),
                'machine' => $step->machine?->only(['id', 'code', 'name']),
                'setup_minutes' => $step->setup_minutes,
                'run_minutes_per_piece' => $step->run_minutes_per_piece,
                'batch_minutes' => $step->batch_minutes,
                'inspection_required' => $step->inspection_required,
                'operation_description' => $step->operation_description,
            ])),
        ];
    }
}
