<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * The format PayRex requires for the text on a card statement.
 *
 * @see https://docs.payrex.com/docs/guide/developer_handbook/statement_descriptor
 */
final class StatementDescriptor implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $isValid = is_string($value)
            && preg_match('/^[^<>\\\\\'"*]{5,22}$/u', $value) === 1
            && preg_match('/\p{Latin}/u', $value) === 1;

        if (! $isValid) {
            $fail('The :attribute must have 5 to 22 characters, at least one letter, and none of these: < > \\ \' " *');
        }
    }
}
