<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\OutputData;

final readonly class StoredMediaData extends OutputData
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
}
