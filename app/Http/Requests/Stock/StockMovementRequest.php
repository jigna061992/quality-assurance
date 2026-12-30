<?php

namespace App\Http\Requests\Stock;

use App\Rules\PlainDecimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;

/**
 * Fields shared by all stock transactions. Rules that depend on the current stock live in
 * MaterialStockService. Routes authorize the user.
 */
abstract class StockMovementRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    protected function movementRules(): array
    {
        return [
            'submission_key' => ['required', 'uuid'],
            'entry_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return list<ValidationRule|string|object>
     */
    protected function quantityRules(): array
    {
        return ['bail', 'required', 'numeric', 'gt:0', new PlainDecimal(12, 6)];
    }

    /**
     * @return array{submission_key: string, entry_date: string, reference?: ?string, notes?: ?string}
     */
    public function movement(): array
    {
        return Arr::only($this->validated(), ['submission_key', 'entry_date', 'reference', 'notes']);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'entry_date.before_or_equal' => 'The date cannot be in the future.',
            'received_date.before_or_equal' => 'The date cannot be in the future.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['entry_date' => 'date', 'item_id' => 'material', 'quality_status' => 'status'];
    }
}
