<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class ImageBlockData extends OutputData
{
    public function __construct(
        public ?string $mediaRef,
        public ?string $mediaPreset,
        public ?string $title,
        public string $altText,
        public ?string $caption,
        public ?string $linkUrl,
        public ?float $focalX,
        public ?float $focalY,
        public ?string $frame,
        public bool $lightbox,
        public ?ResolvedMediaData $media = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $media = DtoValues::nullableAssoc($data, 'media');

        return new self(
            mediaRef: DtoValues::nullableString($data, 'media_ref'),
            mediaPreset: DtoValues::nullableString($data, 'media_preset'),
            title: DtoValues::nullableString($data, 'title'),
            altText: DtoValues::string($data, 'alt_text'),
            caption: DtoValues::nullableString($data, 'caption'),
            linkUrl: DtoValues::nullableString($data, 'link_url'),
            focalX: DtoValues::nullableFloat($data, 'focal_x'),
            focalY: DtoValues::nullableFloat($data, 'focal_y'),
            frame: DtoValues::nullableString($data, 'frame'),
            lightbox: DtoValues::bool($data, 'lightbox'),
            media: $media === null ? null : ResolvedMediaData::fromArray($media),
        );
    }
}
