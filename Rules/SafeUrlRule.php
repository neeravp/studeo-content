<?php

declare(strict_types=1);

namespace Studeo\Content\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Studeo\Content\Support\SafeUrls;

final class SafeUrlRule implements ValidationRule
{
    public function __construct(
        private readonly int $maxLength = 2048,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isValidUrl($value)) {
            return;
        }

        $fail("The {$attribute} must be a valid safe URL or relative path up to {$this->maxLength} characters.");
    }

    private function isValidUrl(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= $this->maxLength && SafeUrls::isSafe($value);
    }
}
