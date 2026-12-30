<?php

namespace App\Http\Requests\Planning;

use App\Enums\RecordStatus;
use App\Models\Shift;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ShiftRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'different:start_time'],
            'break_start' => ['nullable', 'required_with:break_end', 'date_format:H:i'],
            'break_end' => ['nullable', 'required_with:break_start', 'date_format:H:i', 'different:break_start'],
            'working_days' => ['required', 'array'],
            'working_days.*' => ['integer', 'between:1,7', 'distinct'],
            'status' => ['required', Rule::enum(RecordStatus::class)],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_array($this->input('working_days'))) {
            $this->merge(['working_days' => array_map(fn (mixed $day): mixed => is_numeric($day) ? (int) $day : $day, array_values($this->input('working_days')))]);
        }
    }

    /**
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || blank($this->input('break_start'))) {
                return;
            }

            // Also right for a night shift, where the times continue after midnight.
            [[$start, $breakStart], [$breakEnd, $end]] = (new Shift($this->only(['start_time', 'end_time', 'break_start', 'break_end'])))->periods();

            if ($breakStart <= $start || $breakEnd >= $end) {
                $validator->errors()->add('break_start', 'The break must lie inside the shift.');
            }
        }];
    }
}
