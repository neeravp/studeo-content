<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class ResolvedMediaData extends OutputData
{
    public function __construct(
        public string $mediaRef,
        public ?string $preset,
        public string $url,
        public ?string $srcset = null,
        public ?int $width = null,
        public ?int $height = null,
        public ?string $mimeType = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            mediaRef: DtoValues::string($data, 'media_ref'),
            preset: DtoValues::nullableString($data, 'preset'),
            url: DtoValues::string($data, 'url'),
            srcset: DtoValues::nullableString($data, 'srcset'),
            width: DtoValues::nullableInt($data, 'width'),
            height: DtoValues::nullableInt($data, 'height'),
            mimeType: DtoValues::nullableString($data, 'mime_type'),
        );
    }
}
