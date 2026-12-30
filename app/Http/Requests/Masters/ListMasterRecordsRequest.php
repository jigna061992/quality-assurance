<?php

namespace App\Http\Requests\Masters;

use App\Enums\RecordStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListMasterRecordsRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(RecordStatus::class)],
            'machine_group_id' => ['nullable', 'integer'],
        ];
    }

    /**
     * Return to the unfiltered list instead of the previous page.
     */
    protected function getRedirectUrl(): string
    {
        return $this->url();
    }
}
