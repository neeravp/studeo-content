<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class ListItemCreated
{
    public function __construct(
        public int $listItemId,
        public int $listBlockId,
        public int $blockId,
        public int $documentId,
        public ?int $parentId,
        public int $position,
        public string $actorId,
    ) {}
}
