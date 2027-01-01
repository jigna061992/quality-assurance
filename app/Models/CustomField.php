<?php

namespace App\Models;

use App\Enums\CustomFieldType;
use App\Rules\PlainDecimal;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/**
 * An extra field that one industry has on a form. The values are in the custom_values column of the record.
 */
#[Fillable(['industry_template_id', 'module', 'field_name', 'field_label', 'field_type', 'options', 'is_required', 'is_active', 'sort_order'])]
class CustomField extends Model
{
    public const BOM = 'bom';

    public const WORK_ORDER = 'work_order';

    public const QUALITY = 'quality';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field_type' => CustomFieldType::class,
            'options' => 'array',
            'is_required' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<IndustryTemplate, $this>
     */
    public function industryTemplate(): BelongsTo
    {
        return $this->belongsTo(IndustryTemplate::class);
    }

    /**
     * @return list<ValidationRule|string|object>
     */
    public function rules(): array
    {
        return [
            'bail',
            $this->is_required ? 'required' : 'nullable',
            ...match ($this->field_type) {
                CustomFieldType::Text => ['string', 'max:255'],
                CustomFieldType::Number => ['numeric', 'min:0', new PlainDecimal(9, 6)],
                CustomFieldType::Date => ['date_format:Y-m-d'],
                CustomFieldType::Select => ['string', Rule::in($this->options ?? [])],
            },
        ];
    }
}
