<?php

namespace App\Http\Requests\WorkOrders;

use App\Rules\PlainDecimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class PreviewWorkOrderRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer'],
            'planned_quantity' => ['bail', 'nullable', 'numeric', 'gt:0', new PlainDecimal(10, 6)],
        ];
    }
}
