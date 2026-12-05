<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class ReorderBlocksInput extends InputData
{
    /**
     * @param  list<int>  $block_ids
     */
    protected function __construct(
        public string $slot = 'default',
        public array $block_ids = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            slot: (string) ($payload['slot'] ?? 'default'),
            block_ids: self::extractIds($payload['block_ids'] ?? []),
        );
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
