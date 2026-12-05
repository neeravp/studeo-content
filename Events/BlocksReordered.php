<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class BlocksReordered
{
    /**
     * @param  list<int>  $blockIds
     */
    public function __construct(
        public int $articleId,
        public int $documentId,
        public string $slot,
        public array $blockIds,
        public string $actorId,
    ) {}
}
