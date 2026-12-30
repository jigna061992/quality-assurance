<?php

namespace App\Http\Requests\Stock;

class StoreIssueRequest extends StockMovementRequest
{
    public function rules(): array
    {
        return [
            ...$this->movementRules(),
            'quantity' => $this->quantityRules(),
            'batch_id' => ['nullable', 'integer'],
            'reference' => ['required', 'string', 'max:100'],
        ];
    }
}
