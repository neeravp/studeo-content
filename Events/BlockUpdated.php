<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class BlockUpdated
{
    public function __construct(
        public int $blockId,
        public int $articleId,
        public int $documentId,
        public string $type,
        public string $slot,
        public ?string $key,
        public string $actorId,
    ) {}
}
