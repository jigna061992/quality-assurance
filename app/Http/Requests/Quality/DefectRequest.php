<?php

namespace App\Http\Requests\Quality;

use App\Http\Requests\Masters\MasterRecordRequest;
use Illuminate\Validation\Rule;

class DefectRequest extends MasterRecordRequest
{
    public function rules(): array
    {
        return [
            ...$this->commonRules('defects', 'defect'),
            'process_id' => ['nullable', 'integer', Rule::exists('processes', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['process_id' => 'related process'];
    }
}
