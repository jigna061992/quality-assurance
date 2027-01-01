<?php

namespace App\Http\Requests\WorkOrders;

use App\Models\User;
use App\Rules\PlainDecimal;
use App\Support\OwnRecord;
use App\Support\UnitConverter;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Rules that depend on earlier entries live in ProductionEntryService.
 */
class StoreProductionEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->route('step')->canBeRecordedBy($this->user());
    }

    /**
     * Operators always record their own work.
     */
    protected function prepareForValidation(): void
    {
        foreach (['accepted_quantity', 'rework_quantity', 'rejected_quantity'] as $field) {
            $this->merge([$field => $this->input($field) ?? '0']);
        }

        if ($this->user()->cannot('work_orders.manage_progress')) {
            $this->merge(['operator_id' => $this->user()->id]);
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
            'machine_id' => ['nullable', 'integer', OwnRecord::exists('machines')],
            'operator_id' => ['required', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (User::permission('work_orders.record_progress')->whereKey($value)->doesntExist()) {
                    $fail('Select an operator.');
                }
            }],
            'started_at' => ['required', 'date_format:Y-m-d\TH:i'],
            // The server clock is UTC and the form uses local time, so allow for the difference.
            'ended_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:started_at', 'before:'.now()->addDay()->format('Y-m-d\TH:i')],
            'accepted_quantity' => $quantity,
            'rework_quantity' => $quantity,
            'rejected_quantity' => $quantity,
            'rework_step_id' => ['nullable', 'integer'],
            'rework_lot_id' => ['nullable', 'integer'],
            'downtime_reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['ended_at.before' => 'The end cannot be in the future.'];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['machine_id' => 'machine', 'operator_id' => 'operator', 'started_at' => 'start', 'ended_at' => 'end'];
    }

    private function wholePieces(string $attribute, mixed $value, Closure $fail): void
    {
        if (UnitConverter::isCounted($this->route('step')->workOrder->unit) && ! UnitConverter::isWhole((string) $value)) {
            $fail('Enter a whole number of pieces.');
        }
    }
}
