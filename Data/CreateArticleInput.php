<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class CreateArticleInput extends InputData
{
    protected function __construct(
        public ?string $key = null,
        public ?int $position = null,
        public string $layout = 'default',
        public ?string $variant = null,
        public ?string $eyebrow = null,
        public ?string $heading = null,
        public ?string $subheading = null,
        public ?string $icon = null,
        public bool $is_visible = true,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            key: self::nullableString($payload['key'] ?? null),
            position: self::nullableInt($payload['position'] ?? null),
            layout: (string) ($payload['layout'] ?? 'default'),
            variant: self::nullableString($payload['variant'] ?? null),
            eyebrow: self::nullableString($payload['eyebrow'] ?? null),
            heading: self::nullableString($payload['heading'] ?? null),
            subheading: self::nullableString($payload['subheading'] ?? null),
            icon: self::nullableString($payload['icon'] ?? null),
            is_visible: (bool) ($payload['is_visible'] ?? true),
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
}
