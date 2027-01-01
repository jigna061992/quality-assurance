<?php

namespace App\Http\Requests\Planning;

use App\Support\OwnRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UnavailabilityRequest extends FormRequest
{
    protected $errorBag = 'unavailability';

    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'machine_id' => ['required', 'integer', OwnRecord::exists('machines')],
            'start_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'end_at' => ['required', 'date_format:Y-m-d\TH:i', 'after:start_at'],
            'reason' => ['required', 'string', 'max:150'],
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
