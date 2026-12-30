<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * An unsigned decimal in plain notation that fits its database column exactly.
 */
class PlainDecimal implements ValidationRule
{
    public function __construct(private int $integerDigits, private int $decimalPlaces) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $pattern = "/\A\d{1,{$this->integerDigits}}(\.\d{1,{$this->decimalPlaces}})?\z/";

        if (! is_scalar($value) || ! preg_match($pattern, (string) $value)) {
            $fail("The :attribute must be a number with at most {$this->integerDigits} digits before and {$this->decimalPlaces} after the decimal point.");
        }
    }
}
