<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Carbon\Carbon;
use DateTimeInterface;
use Studeo\Content\Support\InputData;

final readonly class PromoteDraftInput extends InputData
{
    protected function __construct(
        public string $documentable_type,
        public string $documentable_id,
        public ?Carbon $published_at = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            documentable_type: self::normalizeType($payload['documentable_type'] ?? ''),
            documentable_id: self::normalizeId($payload['documentable_id'] ?? ''),
            published_at: self::parsePublishedAt($payload['published_at'] ?? null),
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

    private static function parsePublishedAt(mixed $value): ?Carbon
    {
        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (self::isNonBlankString($value)) {
            return Carbon::parse($value);
        }

        return null;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private static function isNonBlankString(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
