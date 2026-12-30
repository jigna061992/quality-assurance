<?php

namespace App\Http\Requests\Planning;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Only the shape of the data. ScheduleService checks the planning rules under a lock.
 */
class PlaceStepRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'machine_id' => ['required', 'integer', Rule::exists('machines', 'id')],
            'start_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'end_at' => ['nullable', 'date_format:Y-m-d\TH:i', 'after:start_at'],
            'allow_carry_over' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['machine_id' => 'machine', 'start_at' => 'start', 'end_at' => 'end'];
    }
}
