<?php

declare(strict_types=1);

namespace Studeo\Content\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Studeo\Content\Support\Keys;

final class SlotNameRule implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isValidSlot($value)) {
            return;
        }

        $fail("The {$attribute} must be a valid lowercase ASCII slot name up to ".Keys::MAX_SLOT_LENGTH.' characters.');
    }

    private function isValidSlot(mixed $value): bool
    {
        return is_string($value) && Keys::isValidSlot($value);
    }
}
