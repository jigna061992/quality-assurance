<?php

namespace App\Http\Requests;

use App\Enums\BomStatus;
use Illuminate\Validation\Rule;

/**
 * The calculator page: opens empty, and calculates once a quantity is submitted.
 */
class MaterialCalculatorRequest extends CalculateMaterialsRequest
{
    protected $redirectRoute = 'boms.calculator';

    public function rules(): array
    {
        if (! $this->isCalculating()) {
            return [];
        }

        return [
            ...parent::rules(),
            'bom_id' => ['required', 'integer', Rule::exists('boms', 'id')->where('status', BomStatus::Active->value)],
        ];
    }

    public function isCalculating(): bool
    {
        return $this->query->has('planned_quantity');
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'bom_id.required' => 'Select a product and its active BOM.',
            'bom_id.exists' => 'The selected BOM is not active.',
        ];
    }
}
