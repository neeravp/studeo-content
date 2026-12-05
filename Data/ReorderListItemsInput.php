<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class ReorderListItemsInput extends InputData
{
    /**
     * @param  list<int>  $item_ids
     */
    protected function __construct(
        public ?int $parent_id = null,
        public array $item_ids = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            parent_id: self::nullableInt($payload['parent_id'] ?? null),
            item_ids: self::extractIds($payload['item_ids'] ?? []),
        );
    }

    private static function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    /**
     * @return list<int>
     */
    private static function extractIds(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_map(self::parseId(...), $raw));
    }

    private static function parseId(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        return self::isDigitString($value) ? (int) $value : -1;
    }

    private static function isDigitString(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[0-9]+\z/', $value) === 1;
    }
}
