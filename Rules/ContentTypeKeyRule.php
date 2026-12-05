<?php

declare(strict_types=1);

namespace Studeo\Content\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Studeo\Content\Support\Keys;

final class ContentTypeKeyRule implements ValidationRule
{
    public function __construct(
        private readonly int $maxLength = Keys::MAX_SLOT_LENGTH,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isValidTypeKey($value)) {
            return;
        }

        $fail("The {$attribute} must be a valid lowercase ASCII block type key up to {$this->maxLength} characters.");
    }

    private function isValidTypeKey(mixed $value): bool
    {
        return is_string($value) && Keys::isValidSegment($value, $this->maxLength);
    }
}
