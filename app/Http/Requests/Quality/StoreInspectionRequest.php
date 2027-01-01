<?php

namespace App\Http\Requests\Quality;

use App\Enums\RecordStatus;
use App\Models\CustomField;
use App\Models\FinishedLot;
use App\Rules\PlainDecimal;
use App\Support\CustomValues;
use App\Support\OwnRecord;
use App\Support\UnitConverter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Rules that depend on the pending pieces of the lot live in FinalInspectionService.
 */
class StoreInspectionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['accepted_quantity', 'rework_quantity', 'rejected_quantity'] as $field) {
            $this->merge([$field => $this->input($field) ?? '0']);
        }

        if (is_array($this->input('defects'))) {
            $this->merge(['defects' => array_values(array_filter($this->input('defects'), fn (mixed $row): bool => is_array($row) && filled(implode('', array_filter($row, is_scalar(...))))))]);
        }
    }

    /**
     * @return array<string, list<ValidationRule|string|object|Closure>>
     */
    public function rules(): array
    {
        $quantity = ['bail', 'numeric', 'min:0', new PlainDecimal(10, 6), $this->wholePieces(...)];

        return [
            'submission_key' => ['required', 'uuid'],
            'inspection_plan_id' => ['required', 'integer'],
            // The server clock is UTC and the form uses local time, so allow for the difference.
            'inspected_at' => ['required', 'date_format:Y-m-d\TH:i', 'before:'.now()->addDay()->format('Y-m-d\TH:i')],
            // FinalInspectionService checks the values against the plan.
            'results' => ['nullable', 'array', 'max:100'],
            'results.*' => ['array', 'max:50'],
            'results.*.*' => ['nullable', 'string', 'max:20'],
            'accepted_quantity' => $quantity,
            'rework_quantity' => $quantity,
            'rejected_quantity' => $quantity,
            'rework_step_id' => ['nullable', 'integer'],
            'defects' => ['nullable', 'array', 'max:20'],
            'defects.*.defect_id' => ['required', 'integer', OwnRecord::exists('defects')->where('status', RecordStatus::Active->value)],
            'defects.*.quantity' => ['bail', 'required', 'numeric', 'gt:0', new PlainDecimal(10, 6), $this->wholePieces(...)],
            'defects.*.reason' => ['required', 'string', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            ...CustomValues::rules(CustomField::QUALITY),
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'correction_reason' => [Rule::requiredIf($this->route('inspection') !== null), 'nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [...CustomValues::attributes(CustomField::QUALITY), 'inspection_plan_id' => 'inspection plan', 'inspected_at' => 'inspection time', 'correction_reason' => 'reason for the correction', 'defects.*.defect_id' => 'defect', 'defects.*.quantity' => 'defect quantity', 'defects.*.reason' => 'rejection reason'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'inspection_plan_id.required' => 'This product has no active inspection plan. A Quality Manager has to activate one first.',
            'inspected_at.before' => 'The inspection time cannot be in the future.',
            'photo.uploaded' => 'The photo is too large for the server. Choose a smaller one.',
        ];
    }

    private function lot(): FinishedLot
    {
        return $this->route('lot') ?? $this->route('inspection')->lot;
    }

    private function wholePieces(string $attribute, mixed $value, Closure $fail): void
    {
        if (UnitConverter::isCounted($this->lot()->workOrder->unit) && ! UnitConverter::isWhole((string) $value)) {
            $fail('Enter a whole number of pieces.');
        }
    }
}
