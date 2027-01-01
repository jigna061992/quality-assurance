<?php

namespace App\Http\Requests\Users;

use App\Models\IndustryTemplate;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MoveToIndustryRequest extends FormRequest
{
    /**
     * @return array<string, list<ValidationRule|string|object>>
     */
    public function rules(): array
    {
        return ['industry_template_id' => [
            'required', 'integer', Rule::notIn([$this->route('user')->industry_template_id]), Rule::exists('industry_templates', 'id')->where('is_active', true),
        ]];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['industry_template_id' => 'industry'];
    }

    public function industry(): IndustryTemplate
    {
        return IndustryTemplate::findOrFail($this->validated('industry_template_id'));
    }
}
