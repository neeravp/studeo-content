<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class UpdateArticleInput extends InputData
{
    /**
     * @param  list<string>  $providedFields
     */
    protected function __construct(
        public ?string $key = null,
        public ?string $layout = null,
        public ?string $variant = null,
        public ?string $eyebrow = null,
        public ?string $heading = null,
        public ?string $subheading = null,
        public ?string $icon = null,
        public ?bool $is_visible = null,
        protected array $providedFields = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            key: self::nullableString($payload['key'] ?? null),
            layout: self::nullableString($payload['layout'] ?? null),
            variant: self::nullableString($payload['variant'] ?? null),
            eyebrow: self::nullableString($payload['eyebrow'] ?? null),
            heading: self::nullableString($payload['heading'] ?? null),
            subheading: self::nullableString($payload['subheading'] ?? null),
            icon: self::nullableString($payload['icon'] ?? null),
            is_visible: self::nullableBool($payload['is_visible'] ?? null),
            providedFields: array_values(array_map(strval(...), array_keys($payload))),
        );
    }

    public function has(string $field): bool
    {
        return in_array($field, $this->providedFields, true);
    }

    private static function nullableString(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    private static function nullableBool(mixed $value): ?bool
    {
        return $value === null ? null : (bool) $value;
    }
}
