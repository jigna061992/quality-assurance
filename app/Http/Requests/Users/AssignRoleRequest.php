<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use App\Support\OwnRecord;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Spatie\Permission\Models\Role;

/**
 * Used to approve an account and to change its role. Only the six operational roles can be assigned.
 */
class AssignRoleRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return ['role_id' => ['required', 'integer', OwnRecord::exists('roles')->where('guard_name', 'web')->whereNot('name', User::ADMINISTRATOR)]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['role_id' => 'role'];
    }

    public function role(): Role
    {
        return Role::findOrFail($this->validated('role_id'));
    }
}
