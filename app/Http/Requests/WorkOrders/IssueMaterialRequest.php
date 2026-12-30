<?php

namespace App\Http\Requests\WorkOrders;

use App\Http\Requests\Stock\StockMovementRequest;
use App\Rules\PlainDecimal;

/**
 * Quantities per batch for one material. Batches left empty are not issued.
 */
class IssueMaterialRequest extends StockMovementRequest
{
    protected function prepareForValidation(): void
    {
        $this->errorBag = "issue-{$this->route('item')->id}";
        $quantities = $this->input('quantities');

        if (is_array($quantities)) {
            $this->merge(['quantities' => array_filter($quantities, fn (mixed $quantity): bool => filled($quantity) && $quantity !== '0')]);
        }
    }

    public function rules(): array
    {
        return [
            ...$this->movementRules(),
            'quantities' => ['required', 'array', 'max:100'],
            'quantities.*' => ['bail', 'numeric', 'gt:0', new PlainDecimal(12, 6)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [...parent::messages(), 'quantities.required' => 'Enter a quantity for at least one batch.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...parent::attributes(), 'quantities.*' => 'quantity'];
    }
}
