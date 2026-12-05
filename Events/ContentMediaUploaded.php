<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class ContentMediaUploaded
{
    public function __construct(
        public string $mediaRef,
        public ?string $preset,
        public string $url,
        public ?int $width,
        public ?int $height,
        public ?string $mimeType,
        public string $actorId,
    ) {}
}
