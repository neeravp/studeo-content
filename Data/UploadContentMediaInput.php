<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use SplFileInfo;
use Studeo\Content\Support\InputData;

final readonly class UploadContentMediaInput extends InputData
{
    protected function __construct(
        public string|SplFileInfo $source,
        public ?string $preset = null,
        public ?string $documentable_type = null,
        public ?string $documentable_id = null,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromValidated(array $payload): self
    {
        return new self(
            source: self::resolveSource($payload['source'] ?? ''),
            preset: self::nullableString($payload['preset'] ?? null),
            documentable_type: self::nullableString($payload['documentable_type'] ?? null),
            documentable_id: self::nullableString($payload['documentable_id'] ?? null),
        );
    }

    private static function resolveSource(mixed $source): string|SplFileInfo
    {
        if ($source instanceof SplFileInfo) {
            return $source;
        }

        return is_string($source) ? $source : '';
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
