<?php

namespace App\Http\Requests;

use App\Rules\PlainDecimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CalculateMaterialsRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'planned_quantity' => ['bail', 'required', 'numeric', 'gt:0', new PlainDecimal(12, 6)],
        ];
    }

    public function plannedQuantity(): string
    {
        return (string) $this->validated('planned_quantity');
    }
}
