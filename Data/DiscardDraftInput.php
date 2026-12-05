<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class DiscardDraftInput extends InputData
{
    protected function __construct(
        public string $documentable_type,
        public string $documentable_id,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            documentable_type: self::normalizeType($payload['documentable_type'] ?? ''),
            documentable_id: self::normalizeId($payload['documentable_id'] ?? ''),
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
}
