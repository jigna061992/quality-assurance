<?php

namespace App\Http\Requests\Masters;

use App\Enums\RecordStatus;
use App\Support\OwnRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Fields shared by all master records. Routes authorize the user.
 */
abstract class MasterRecordRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    protected function commonRules(string $table, string $routeParameter): array
    {
        return [
            'code' => ['required', 'string', 'max:50', 'regex:/\A[A-Za-z0-9._\/-]+\z/', OwnRecord::unique($table)->ignore($this->route($routeParameter))],
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(RecordStatus::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'code.regex' => 'The code may contain only letters, numbers, dots, dashes, underscores and slashes.',
        ];
    }
}
