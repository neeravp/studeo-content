<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class UpdateBlockInput extends InputData
{
    /**
     * @param  array<string, mixed>|null  $payload
     * @param  list<string>  $providedFields
     */
    protected function __construct(
        public ?string $key = null,
        public ?bool $is_visible = null,
        public ?array $payload = null,
        protected array $providedFields = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            key: self::nullableString($payload['key'] ?? null),
            is_visible: self::nullableBool($payload['is_visible'] ?? null),
            payload: self::extractBlockPayload($payload['payload'] ?? null),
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

    /**
     * @return array<string, mixed>|null
     */
    private static function extractBlockPayload(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        /** @var array<string, mixed> $value */
        return $value;
    }
}
