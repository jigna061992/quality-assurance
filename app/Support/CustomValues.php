<?php

namespace App\Support;

use App\Models\CustomField;

/**
 * Validation of the custom fields that the current industry has on a form. Without such fields a
 * form keeps exactly its own rules.
 */
final class CustomValues
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(string $module): array
    {
        $fields = app(CurrentIndustry::class)->customFields($module);

        return $fields->isEmpty() ? [] : [
            'custom_values' => ['nullable', 'array'],
            ...$fields->mapWithKeys(fn (CustomField $field): array => ["custom_values.{$field->field_name}" => $field->rules()])->all(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(string $module): array
    {
        return app(CurrentIndustry::class)->customFields($module)
            ->mapWithKeys(fn (CustomField $field): array => ["custom_values.{$field->field_name}" => mb_strtolower($field->field_label)])->all();
    }
}
