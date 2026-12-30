<?php

namespace App\Http\Requests\Planning;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Period shown on the schedule board and in the load view.
 */
class ShowPlanRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'days' => ['nullable', Rule::in([1, 3, 7])],
        ];
    }

    public function from(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->validated('from') ?? today()->toDateString());
    }

    public function numberOfDays(): int
    {
        return (int) ($this->validated('days') ?? 7);
    }
}
