<?php

namespace App\Support;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Validation rules that only see the records of the current industry. The database rules of Laravel
 * do not know the scope of the models.
 */
final class OwnRecord
{
    public static function exists(string $table): Exists
    {
        return Rule::exists($table, 'id')->where('industry_template_id', app(CurrentIndustry::class)->id());
    }

    public static function unique(string $table): Unique
    {
        return Rule::unique($table)->where('industry_template_id', app(CurrentIndustry::class)->id());
    }
}
