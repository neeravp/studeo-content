<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class StampRepeatableArticleInput extends InputData
{
    protected function __construct(
        public ?string $key = null,
        public ?int $position = null,
        public ?string $eyebrow = null,
        public ?string $heading = null,
        public ?string $subheading = null,
        public ?string $icon = null,
        public ?string $variant = null,
        public ?bool $is_visible = null,
        public ?string $blueprint_key = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload = []): self
    {
        return new self(
            key: self::nullableString($payload['key'] ?? null),
            position: self::nullableInt($payload['position'] ?? null),
            eyebrow: self::nullableString($payload['eyebrow'] ?? null),
            heading: self::nullableString($payload['heading'] ?? null),
            subheading: self::nullableString($payload['subheading'] ?? null),
            icon: self::nullableString($payload['icon'] ?? null),
            variant: self::nullableString($payload['variant'] ?? null),
            is_visible: array_key_exists('is_visible', $payload) ? (bool) $payload['is_visible'] : null,
            blueprint_key: self::nullableTrimmedString($payload['blueprint_key'] ?? null),
        );
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private static function nullableTrimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
