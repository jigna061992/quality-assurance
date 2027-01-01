<?php

namespace App\Services;

use App\Models\Process;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProcessMasterService
{
    /**
     * Save a process together with its compatible machine types.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<int|string>  $machineTypeIds
     *
     * @throws ValidationException
     */
    public function save(Process $process, array $attributes, array $machineTypeIds, User $user): Process
    {
        if (! $process->exists) {
            $process->created_by = $user->id;
        }

        try {
            DB::transaction(function () use ($process, $attributes, $machineTypeIds, $user): void {
                $process->fill([...$attributes, 'updated_by' => $user->id])->save();
                $codes = fn (): array => $process->machineTypes()->pluck('code')->all();
                $before = $codes();

                if (array_filter($process->machineTypes()->sync($machineTypeIds)) !== []) {
                    $process->audit('machine_types_changed', ['machine_types' => $before], ['machine_types' => $codes()]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            // The same form was submitted twice at the same moment, so both passed validation.
            throw ValidationException::withMessages(['code' => 'The code has already been taken.']);
        }

        return $process;
    }
}
