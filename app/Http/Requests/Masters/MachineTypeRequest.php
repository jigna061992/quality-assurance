<?php

namespace App\Http\Requests\Masters;

use App\Enums\MachineAvailability;
use App\Rules\PlainDecimal;
use App\Support\OwnRecord;
use Illuminate\Validation\Rule;

class MachineTypeRequest extends MasterRecordRequest
{
    public function rules(): array
    {
        return [
            ...$this->commonRules('machine_types', 'machineType'),
            'machine_group_id' => ['required', 'integer', OwnRecord::exists('machine_groups')],
            'capacity' => ['bail', 'nullable', 'numeric', 'gt:0', new PlainDecimal(12, 6)],
            'capacity_unit' => ['nullable', 'required_with:capacity', 'string', 'max:50'],
            'default_availability' => ['required', Rule::enum(MachineAvailability::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['machine_group_id' => 'machine group'];
    }
}
