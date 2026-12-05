<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\InputData;

final readonly class SyncDocumentBlueprintInput extends InputData
{
    protected function __construct(
        public ?string $blueprint_key = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload = []): self
    {
        return new self(
            blueprint_key: self::nullableTrimmedString($payload['blueprint_key'] ?? null),
        );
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
