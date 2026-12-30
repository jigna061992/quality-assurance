<?php

namespace App\Http\Requests\Masters;

class MachineGroupRequest extends MasterRecordRequest
{
    public function rules(): array
    {
        return $this->commonRules('machine_groups', 'machineGroup');
    }
}
