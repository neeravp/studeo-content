<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class StartDraftInput extends InputData
{
    protected function __construct(
        public string $documentable_type,
        public string $documentable_id,
        public ?string $blueprint_key = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            documentable_type: self::normalizeType($payload['documentable_type'] ?? ''),
            documentable_id: self::normalizeId($payload['documentable_id'] ?? ''),
            blueprint_key: self::nullableTrimmedString($payload['blueprint_key'] ?? null),
        );
    }

    private static function normalizeType(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    private static function normalizeId(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) ? trim($value) : '';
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
