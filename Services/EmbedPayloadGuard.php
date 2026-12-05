<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Exceptions\InvalidEmbedException;
use Studeo\Content\Support\Keys;

final class EmbedPayloadGuard
{
    /**
     * Enforce disabled-by-default gating, scalar-only params, and raw HTML/script rejection.
     *
     * @param  array<mixed, mixed>  $params
     * @return array<string, bool|float|int|string|null>
     */
    public function assertSafe(string $provider, ?string $reference = null, array $params = []): array
    {
        if (! $this->embedsEnabled()) {
            throw InvalidEmbedException::embedsDisabled();
        }

        if (! Keys::isValidSegment($provider)) {
            throw InvalidEmbedException::disallowedProvider($provider);
        }

        $this->assertSafeReference($reference);

        return $this->normalizeSafeParams($params);
    }

    private function embedsEnabled(): bool
    {
        return config('content.embeds.enabled', false) === true;
    }

    private function assertSafeReference(?string $reference): void
    {
        if ($reference === null) {
            return;
        }

        if ($this->hasUnsafeString($reference)) {
            throw InvalidEmbedException::unsafePayload('embed reference contains disallowed control characters, markup, or dangerous URI schemes');
        }
    }

    /**
     * @param  array<mixed, mixed>  $params
     * @return array<string, bool|float|int|string|null>
     */
    private function normalizeSafeParams(array $params): array
    {
        $normalized = [];

        foreach ($params as $key => $value) {
            $this->appendSafeParam($key, $value, $normalized);
        }

        return $normalized;
    }

    /**
     * @param  array<string, bool|float|int|string|null>  $normalized
     */
    private function appendSafeParam(mixed $key, mixed $value, array &$normalized): void
    {
        $validKey = $this->requireValidParamKey($key);
        $scalarValue = $this->requireScalarOrNull($validKey, $value);
        $this->assertSafeScalarString($validKey, $scalarValue);
        $normalized[$validKey] = $scalarValue;
    }

    private function requireValidParamKey(mixed $key): string
    {
        if (! is_string($key)) {
            throw InvalidEmbedException::invalidParams('parameter keys must be non-empty ASCII identifiers');
        }

        if (preg_match('/\A[a-zA-Z0-9_.-]+\z/', $key) !== 1) {
            throw InvalidEmbedException::invalidParams('parameter keys must be non-empty ASCII identifiers');
        }

        return $key;
    }

    private function requireScalarOrNull(string $key, mixed $value): bool|float|int|string|null
    {
        if (! $this->isScalarOrNull($value)) {
            throw InvalidEmbedException::invalidParams("parameter [{$key}] must be scalar or null");
        }

        /** @var bool|float|int|string|null $value */
        return $value;
    }

    private function assertSafeScalarString(string $key, bool|float|int|string|null $value): void
    {
        if (! is_string($value)) {
            return;
        }

        if ($this->hasUnsafeString($value)) {
            throw InvalidEmbedException::unsafePayload("parameter [{$key}] contains disallowed markup or URI scheme");
        }
    }

    private function isScalarOrNull(mixed $value): bool
    {
        return $value === null
            || is_bool($value)
            || is_int($value)
            || is_string($value)
            || $this->isFiniteFloat($value);
    }

    private function isFiniteFloat(mixed $value): bool
    {
        return is_float($value) && is_finite($value);
    }

    private function hasUnsafeString(string $value): bool
    {
        return $this->hasControlCharacters($value)
            || $this->hasMarkupDelimiters($value)
            || $this->hasUnsafeUriScheme($value);
    }

    private function hasControlCharacters(string $value): bool
    {
        return preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) === 1;
    }

    private function hasMarkupDelimiters(string $value): bool
    {
        return str_contains($value, '<') || str_contains($value, '>');
    }

    private function hasUnsafeUriScheme(string $value): bool
    {
        $decoded = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/(?:^|[\s"\'(=,])(?:javascript|vbscript|data)\s*:/i', $decoded) === 1;
    }
}
