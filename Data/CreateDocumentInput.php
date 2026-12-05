<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Carbon\Carbon;
use DateTimeInterface;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Support\InputData;

final readonly class CreateDocumentInput extends InputData
{
    protected function __construct(
        public string $documentable_type,
        public string $documentable_id,
        public DocumentState $state = DocumentState::Published,
        public ?string $blueprint_key = null,
        public ?Carbon $published_at = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            documentable_type: trim((string) ($payload['documentable_type'] ?? '')),
            documentable_id: self::normalizeId($payload['documentable_id'] ?? ''),
            state: self::resolveState($payload['state'] ?? DocumentState::Published),
            blueprint_key: self::nullableString($payload['blueprint_key'] ?? null),
            published_at: self::parsePublishedAt($payload['published_at'] ?? null),
        );
    }

    private static function normalizeId(mixed $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) ? trim($value) : '';
    }

    private static function resolveState(mixed $value): DocumentState
    {
        if ($value instanceof DocumentState) {
            return $value;
        }

        if (is_string($value)) {
            return DocumentState::from($value);
        }

        return DocumentState::Published;
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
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
