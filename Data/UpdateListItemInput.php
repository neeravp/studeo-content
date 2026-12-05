<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class UpdateListItemInput extends InputData
{
    /**
     * @param  list<string>  $providedFields
     */
    protected function __construct(
        public ?int $parent_id = null,
        public ?string $label = null,
        public ?string $body = null,
        public ?string $url = null,
        public ?string $icon = null,
        protected array $providedFields = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            parent_id: self::nullableInt($payload['parent_id'] ?? null),
            label: self::nullableString($payload['label'] ?? null),
            body: self::nullableString($payload['body'] ?? null),
            url: self::nullableString($payload['url'] ?? null),
            icon: self::nullableString($payload['icon'] ?? null),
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

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
