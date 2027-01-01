<?php

namespace App\Http\Requests;

use Illuminate\Support\Str;

/**
 * Only the routing steps of a draft BOM. Anything else in the request is ignored.
 */
class UpdateRoutingRequest extends UpdateBOMRequest
{
    public function rules(): array
    {
        return [
            ...array_filter(parent::rules(), fn (string $field): bool => Str::startsWith($field, 'routing_steps'), ARRAY_FILTER_USE_KEY),
            'routing_steps' => ['required', 'array', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'routing_steps.required' => 'Add at least one routing step.'];
    }
}
