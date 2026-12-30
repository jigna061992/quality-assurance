<?php

namespace App\Http\Requests\Stock;

use Illuminate\Validation\Rule;

class StoreAdjustmentRequest extends StockMovementRequest
{
    protected $errorBag = 'adjustment';

    public function rules(): array
    {
        return [
            ...$this->movementRules(),
            'direction' => ['required', Rule::in(['increase', 'decrease'])],
            'quantity' => $this->quantityRules(),
            'notes' => ['required', 'string', 'max:1000'],
        ];
    }

    public function signedQuantity(): string
    {
        return ($this->validated('direction') === 'decrease' ? '-' : '').$this->validated('quantity');
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'notes' => 'reason'];
    }
}
