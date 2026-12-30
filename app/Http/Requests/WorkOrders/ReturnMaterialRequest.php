<?php

namespace App\Http\Requests\WorkOrders;

use App\Http\Requests\Stock\StockMovementRequest;

class ReturnMaterialRequest extends StockMovementRequest
{
    protected function prepareForValidation(): void
    {
        $this->errorBag = "return-{$this->route('batch')->id}";
    }

    public function rules(): array
    {
        return [...$this->movementRules(), 'quantity' => $this->quantityRules()];
    }
}
