<?php

namespace App\Http\Requests\Stock;

use App\Rules\PlainDecimal;
use App\Support\UnitConverter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CheckBomStockRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        $quantity = ['bail', 'nullable', 'numeric', 'gt:0', new PlainDecimal(12, 6)];

        return [
            'base_quantity' => $quantity,
            'planned_quantity' => $quantity,
            'lines' => ['required', 'array', 'max:200'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.quantity' => $quantity,
            'lines.*.unit' => ['nullable', 'string', Rule::in(UnitConverter::units())],
            'lines.*.wastage_percent' => ['bail', 'nullable', 'numeric', 'min:0', new PlainDecimal(3, 4)],
        ];
    }
}
