<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

class WhatsAppPhone implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * Phone numbers are accepted in international format (with or without the
     * leading "+"); formatting characters (spaces, dashes, parentheses) are
     * ignored. 8–15 digits match the E.164 international number plan.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $digits = preg_replace('/\D/', '', (string) $value);

        if ($digits === null || strlen($digits) < 8 || strlen($digits) > 15) {
            $fail('The :attribute must be a valid international phone number with country code.');
        }
    }
}
