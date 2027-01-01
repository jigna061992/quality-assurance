<?php

namespace App\Http\Requests\Users;

use App\Enums\AccountStatus;
use App\Enums\ApprovalStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListUsersRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'role_id' => ['nullable', 'integer'],
            'approval_status' => ['nullable', Rule::enum(ApprovalStatus::class)],
            'account_status' => ['nullable', Rule::enum(AccountStatus::class)],
        ];
    }
}
