<?php

namespace App\Http\Requests\Stock;

class StoreReturnRequest extends StockMovementRequest
{
    protected $errorBag = 'return';

    public function rules(): array
    {
        return [
            ...$this->movementRules(),
            'quantity' => $this->quantityRules(),
            'reference' => ['required', 'string', 'max:100'],
        ];
    }
}
