<?php

namespace App\Http\Requests\Masters;

use App\Enums\MachineAvailability;
use App\Rules\PlainDecimal;
use App\Support\OwnRecord;
use Illuminate\Validation\Rule;

class MachineRequest extends MasterRecordRequest
{
    public function rules(): array
    {
        return [
            ...$this->commonRules('machines', 'machine'),
            'machine_type_id' => ['required', 'integer', OwnRecord::exists('machine_types')],
            'specifications' => ['nullable', 'string', 'max:2000'],
            'capacity' => ['bail', 'nullable', 'numeric', 'gt:0', new PlainDecimal(12, 6)],
            'capacity_unit' => ['nullable', 'required_with:capacity', 'string', 'max:50'],
            'availability' => ['required', Rule::enum(MachineAvailability::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['machine_type_id' => 'machine type'];
    }
}
