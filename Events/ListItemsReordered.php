<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class ListItemsReordered
{
    /**
     * @param  list<int>  $itemIds
     */
    public function __construct(
        public int $listBlockId,
        public int $blockId,
        public int $documentId,
        public ?int $parentId,
        public array $itemIds,
        public string $actorId,
    ) {}
}
