<?php

declare(strict_types=1);

namespace Studeo\Content\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;
use Studeo\Content\Support\Keys;

final class DotPathRule implements ValidationRule
{
    public function __construct(
        private readonly int $maxDepth = Keys::MAX_PATH_DEPTH,
    ) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isValidPath($value)) {
            return;
        }

        $fail("The {$attribute} must be a valid dot-separated key path with at most {$this->maxDepth} segments.");
    }

    private function isValidPath(mixed $value): bool
    {
        return is_string($value) && Keys::isValidPath($value, $this->maxDepth);
    }
}
