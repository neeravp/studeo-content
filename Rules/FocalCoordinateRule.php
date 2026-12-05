<?php

declare(strict_types=1);

namespace Studeo\Content\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

final class FocalCoordinateRule implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->isValidCoordinate($value)) {
            return;
        }

        $fail("The {$attribute} must be a focal point percentage between 0 and 100.");
    }

    private function isValidCoordinate(mixed $value): bool
    {
        $numeric = $this->toFiniteFloat($value);

        if ($numeric === null) {
            return false;
        }

        return $this->isWithinPercentageRange($numeric);
    }

    private function toFiniteFloat(mixed $value): ?float
    {
        if ($this->isFiniteNumber($value)) {
            return (float) $value;
        }

        if ($this->isStrictDecimalString($value)) {
            return (float) $value;
        }

        return null;
    }

    private function isFiniteNumber(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value);
    }

    private function isStrictDecimalString(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A\d+(?:\.\d+)?\z/', $value) === 1;
    }

    private function isWithinPercentageRange(float $value): bool
    {
        return $value >= 0.0 && $value <= 100.0;
    }
}
