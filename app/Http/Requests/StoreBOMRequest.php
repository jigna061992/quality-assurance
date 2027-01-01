<?php

namespace App\Http\Requests;

use App\Models\CustomField;
use App\Rules\PlainDecimal;
use App\Support\CustomValues;
use App\Support\OwnRecord;
use App\Support\UnitConverter;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Checks the shape of the input. Rules that depend on master data or on other
 * BOMs live in BOMValidationService. Routes authorize the user.
 */
class StoreBOMRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', OwnRecord::exists('items')],
            'version' => ['nullable', 'integer', 'between:1,999999'],
            ...$this->contentRules(),
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    protected function contentRules(): array
    {
        $unit = ['required', 'string', Rule::in(UnitConverter::units())];
        // Times left empty are taken from the process master.
        $minutes = ['bail', 'nullable', 'numeric', 'min:0', new PlainDecimal(8, 4)];

        return [
            'base_quantity' => ['bail', 'required', 'numeric', 'gt:0', new PlainDecimal(12, 6)],
            'unit' => $unit,
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:2000'],
            ...CustomValues::rules(CustomField::BOM),

            'materials' => ['required', 'array', 'max:200'],
            'materials.*' => ['array'],
            'materials.*.item_id' => ['required', 'integer'],
            'materials.*.quantity' => ['bail', 'required', 'numeric', 'gt:0', new PlainDecimal(12, 6)],
            'materials.*.unit' => $unit,
            'materials.*.wastage_percent' => ['bail', 'nullable', 'numeric', 'min:0', new PlainDecimal(3, 4)],
            'materials.*.step_number' => ['nullable', 'integer'],

            'routing_steps' => ['nullable', 'array', 'max:100'],
            'routing_steps.*' => ['array'],
            'routing_steps.*.step_number' => ['required', 'integer', 'between:1,9999', 'distinct'],
            'routing_steps.*.process_id' => ['required', 'integer'],
            'routing_steps.*.machine_group_id' => ['required', 'integer'],
            'routing_steps.*.machine_type_id' => ['nullable', 'integer'],
            'routing_steps.*.machine_id' => ['nullable', 'integer'],
            'routing_steps.*.setup_minutes' => $minutes,
            'routing_steps.*.run_minutes_per_piece' => $minutes,
            'routing_steps.*.batch_minutes' => $minutes,
            'routing_steps.*.inspection_required' => ['nullable', 'boolean'],
            'routing_steps.*.operation_description' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'materials.required' => 'Add at least one material.',
            'routing_steps.*.step_number.distinct' => 'Step numbers must be unique within a BOM.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...CustomValues::attributes(CustomField::BOM),
            'product_id' => 'product',
            'materials.*.item_id' => 'material',
            'materials.*.quantity' => 'quantity',
            'materials.*.unit' => 'unit',
            'materials.*.wastage_percent' => 'wastage percentage',
            'materials.*.step_number' => 'routing step',
            'routing_steps.*.step_number' => 'step number',
            'routing_steps.*.process_id' => 'process',
            'routing_steps.*.machine_group_id' => 'machine group',
            'routing_steps.*.setup_minutes' => 'setup minutes',
            'routing_steps.*.run_minutes_per_piece' => 'run minutes per piece',
            'routing_steps.*.machine_type_id' => 'machine type',
            'routing_steps.*.machine_id' => 'machine',
            'routing_steps.*.batch_minutes' => 'batch minutes',
            'routing_steps.*.inspection_required' => 'inspection required',
            'routing_steps.*.operation_description' => 'operation description',
        ];
    }
}
