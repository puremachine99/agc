<?php

namespace App\Rules;

use App\Services\SplitterChain;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Checks a box's splitter chain: unique keys, known ratios, and every
 * splitter fed from an existing, unused output of an earlier splitter.
 */
class ValidSplitterChain implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_array($value)) {
            return;
        }

        $error = SplitterChain::validationError($value);

        if ($error !== null) {
            $fail($error);
        }
    }
}
