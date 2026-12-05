<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class ArticlesReordered
{
    /**
     * @param  list<int>  $articleIds
     */
    public function __construct(
        public int $sectionId,
        public int $documentId,
        public array $articleIds,
        public string $actorId,
    ) {}
}
