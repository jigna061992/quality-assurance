<?php

namespace App\Http\Requests\Quality;

use App\Enums\ItemType;
use App\Enums\ParameterType;
use App\Http\Requests\Masters\MasterRecordRequest;
use App\Support\OwnRecord;
use Closure;
use Illuminate\Validation\Rule;

class InspectionPlanRequest extends MasterRecordRequest
{
    private const SIGNED_DECIMAL = 'regex:/\A-?\d{1,9}(\.\d{1,6})?\z/';

    /**
     * Yes/no lines have no unit and no limits.
     */
    protected function prepareForValidation(): void
    {
        if (is_array($this->input('items'))) {
            $this->merge(['items' => array_values(array_map(
                fn (mixed $line): mixed => is_array($line) && ($line['type'] ?? null) === ParameterType::YesNo->value ? [...$line, 'unit' => null, 'minimum' => null, 'maximum' => null] : $line,
                $this->input('items'),
            ))]);
        }
    }

    public function rules(): array
    {
        $limit = ['bail', 'required_if:items.*.type,'.ParameterType::Measured->value, 'nullable', self::SIGNED_DECIMAL];

        return [
            ...$this->commonRules('inspection_plans', 'inspectionPlan'),
            'item_id' => ['required', 'integer', OwnRecord::exists('items')->where('type', ItemType::Product->value), $this->keepsProduct(...)],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.parameter' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'items.*.type' => ['required', Rule::enum(ParameterType::class)],
            'items.*.unit' => ['required_if:items.*.type,'.ParameterType::Measured->value, 'nullable', 'string', 'max:20'],
            'items.*.minimum' => $limit,
            'items.*.maximum' => [...$limit, $this->isNotBelowMinimum(...)],
            'items.*.sample_size' => ['required', 'integer', 'between:1,50'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'item_id' => 'product', 'items' => 'inspection parameters', 'items.*.parameter' => 'parameter', 'items.*.type' => 'inspection type',
            'items.*.unit' => 'unit', 'items.*.minimum' => 'minimum', 'items.*.maximum' => 'maximum', 'items.*.sample_size' => 'sample size',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'items.required' => 'Add at least one inspection parameter.',
            'items.*.unit.required_if' => 'A measured parameter needs a unit.',
            'items.*.minimum.required_if' => 'A measured parameter needs a minimum.',
            'items.*.maximum.required_if' => 'A measured parameter needs a maximum.',
            'items.*.minimum.regex' => 'The minimum must be a number.',
            'items.*.maximum.regex' => 'The maximum must be a number.',
        ];
    }

    /**
     * Inspections that used this plan would otherwise point to the plan of another product.
     */
    private function keepsProduct(string $attribute, mixed $value, Closure $fail): void
    {
        $plan = $this->route('inspectionPlan');

        if ($plan !== null && (int) $value !== $plan->item_id && $plan->isReferenced()) {
            $fail('Inspections already used this plan, so its product cannot change. Create a new plan instead.');
        }
    }

    private function isNotBelowMinimum(string $attribute, mixed $value, Closure $fail): void
    {
        $minimum = $this->input(str_replace('.maximum', '.minimum', $attribute));

        if (is_numeric($minimum) && (float) $value < (float) $minimum) {
            $fail('The maximum cannot be below the minimum.');
        }
    }
}
