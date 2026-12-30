<?php

namespace App\Http\Requests\Masters;

use App\Enums\RecordStatus;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * A new process entered on the BOM form: one machine group and one machine type instead
 * of the full list of compatible types.
 */
class StoreRoutingProcessRequest extends ProcessRequest
{
    public function rules(): array
    {
        $active = RecordStatus::Active->value;

        return [
            ...Arr::except(parent::rules(), ['machine_type_ids', 'machine_type_ids.*']),
            'machine_group_id' => ['bail', 'required', 'integer', Rule::exists('machine_groups', 'id')->where('status', $active)],
            'default_machine_type_id' => ['bail', 'required', 'integer', Rule::exists('machine_types', 'id')->where('status', $active)->where('machine_group_id', $this->integer('machine_group_id'))],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'machine_group_id.exists' => 'Select an active machine group.',
            'default_machine_type_id.exists' => 'Select an active machine type that belongs to the selected machine group.',
        ];
    }
}
