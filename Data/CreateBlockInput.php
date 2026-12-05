<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class CreateBlockInput extends InputData
{
    /**
     * @param  array<string, mixed>  $payload
     */
    protected function __construct(
        public string $type,
        public string $slot = 'default',
        public ?string $key = null,
        public ?int $position = null,
        public bool $is_visible = true,
        public array $payload = [],
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            type: (string) ($payload['type'] ?? ''),
            slot: (string) ($payload['slot'] ?? 'default'),
            key: self::nullableString($payload['key'] ?? null),
            position: self::nullableInt($payload['position'] ?? null),
            is_visible: (bool) ($payload['is_visible'] ?? true),
            payload: self::extractBlockPayload($payload['payload'] ?? []),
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

    /**
     * @return array<string, mixed>
     */
    private static function extractBlockPayload(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        /** @var array<string, mixed> $value */
        return $value;
    }
}
