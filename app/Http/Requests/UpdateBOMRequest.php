<?php

namespace App\Http\Requests;

/**
 * Product and version identify a BOM and cannot be changed after creation.
 */
class UpdateBOMRequest extends StoreBOMRequest
{
    public function rules(): array
    {
        return [
            ...$this->contentRules(),
            'materials.*.id' => ['nullable', 'integer', 'distinct'],
            'routing_steps.*.id' => ['nullable', 'integer', 'distinct'],
        ];
    }
}
