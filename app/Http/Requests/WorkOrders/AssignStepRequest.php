<?php

namespace App\Http\Requests\WorkOrders;

use App\Models\Machine;
use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class AssignStepRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object|Closure>>
     */
    public function rules(): array
    {
        $step = $this->route('step');

        return [
            'machine_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($step): void {
                $machine = Machine::with('machineType')->find($value);

                if ($machine === null || ! $step->accepts($machine)) {
                    $fail("Select an active machine for {$step->process_name}.");
                }
            }],
            'operator_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail): void {
                if (User::permission('work_orders.record_progress')->whereKey($value)->doesntExist()) {
                    $fail('Select an operator.');
                }
            }],
        ];
    }
}
