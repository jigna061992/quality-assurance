<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Only these fields are used: a role, permission or status in the request is ignored.
 */
class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(self::normalize($this->only(['employee_id', 'email'])));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function normalize(array $input): array
    {
        foreach (['employee_id' => 'upper', 'email' => 'lower'] as $field => $case) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = str($input[$field])->trim()->{$case}()->toString();
            }
        }

        return $input;
    }

    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Without "@", so that it is never mistaken for an email address at login.
            'employee_id' => ['required', 'string', 'max:50', 'regex:/\A[A-Z0-9][A-Z0-9._\/-]*\z/', Rule::unique(User::class)],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'phone' => ['required', 'string', 'regex:/\A\+?[0-9][0-9 -]{6,18}\z/'],
            // Only a request: the administrator of this industry decides.
            'industry_template_id' => ['required', 'integer', Rule::exists('industry_templates', 'id')->where('is_active', true)],
            'password' => ['required', 'string', 'max:72', 'confirmed', Password::min(8)->letters()->numbers()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['name' => 'full name', 'employee_id' => 'employee ID', 'email' => 'email address', 'phone' => 'phone number', 'industry_template_id' => 'industry'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'employee_id.regex' => 'The employee ID may contain letters, numbers, dots, slashes, dashes and underscores.',
            'phone.regex' => 'Enter a valid phone number.',
        ];
    }
}
