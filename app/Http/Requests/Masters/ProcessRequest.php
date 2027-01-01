<?php

namespace App\Http\Requests\Masters;

use App\Enums\RecordStatus;
use App\Models\Process;
use App\Rules\PlainDecimal;
use App\Support\OwnRecord;
use Closure;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProcessRequest extends MasterRecordRequest
{
    public function rules(): array
    {
        $minutes = ['numeric', 'min:0', new PlainDecimal(8, 4)];

        $commonRules = $this->commonRules('processes', 'process');

        return [
            ...$commonRules,
            'name' => [...$commonRules['name'], $this->uniqueName(...)],
            'category' => ['nullable', 'string', 'max:100'],
            'default_setup_minutes' => ['bail', 'required', ...$minutes],
            // Batch processes such as curing may have no time per piece.
            'default_run_minutes_per_piece' => ['bail', 'required', ...$minutes, Rule::when(! $this->boolean('is_batch_process'), 'gt:0')],
            'is_batch_process' => ['required', 'boolean'],
            'default_batch_minutes' => ['bail', 'nullable', ...$minutes],
            'inspection_required' => ['required', 'boolean'],
            'inspection_notes' => ['nullable', 'string', 'max:2000'],
            'default_machine_type_id' => ['bail', 'nullable', 'required_with:default_machine_id', 'integer', 'in_array:machine_type_ids.*'],
            'default_machine_id' => ['bail', 'nullable', 'integer', OwnRecord::exists('machines')->where('status', RecordStatus::Active->value)->where('machine_type_id', $this->integer('default_machine_type_id'))],
            'machine_type_ids' => ['required', 'array'],
            'machine_type_ids.*' => ['integer', 'distinct', OwnRecord::exists('machine_types')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'machine_type_ids.required' => 'Select at least one compatible machine type.',
            'default_setup_minutes.min' => 'Setup time cannot be negative.',
            'default_run_minutes_per_piece.min' => 'Run time per piece must be greater than zero.',
            'default_run_minutes_per_piece.gt' => 'Run time per piece must be greater than zero.',
            'default_machine_type_id.in_array' => 'The default machine type must be one of the compatible machine types.',
            'default_machine_id.exists' => 'Select an active machine of the default machine type.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'default_setup_minutes' => 'setup time',
            'default_run_minutes_per_piece' => 'run time per piece',
            'default_batch_minutes' => 'batch time',
            'default_machine_type_id' => 'machine type',
            'default_machine_id' => 'default machine',
            'machine_group_id' => 'machine group',
        ];
    }

    /**
     * Names differ by more than upper and lower case, on every database.
     */
    private function uniqueName(string $attribute, mixed $value, Closure $fail): void
    {
        $isTaken = is_string($value) && Process::whereRaw('lower(name) = ?', [Str::lower($value)])
            ->when($this->route('process'), fn ($query, Process $process) => $query->whereKeyNot($process->id))
            ->exists();

        if ($isTaken) {
            $fail('A process with this name already exists.');
        }
    }
}
