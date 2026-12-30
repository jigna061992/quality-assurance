<?php

namespace App\Http\Requests\Planning;

use App\Models\CalendarException;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class HolidayRequest extends FormRequest
{
    protected $errorBag = 'holiday';

    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'date' => ['bail', 'required', 'date_format:Y-m-d', function (string $attribute, mixed $value, Closure $fail): void {
                if (CalendarException::holidays()->whereDate('start_at', $value)->exists()) {
                    $fail('This date is already a holiday.');
                }
            }],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
