<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class SectionsReordered
{
    /**
     * @param  list<int>  $sectionIds
     */
    public function __construct(
        public int $documentId,
        public array $sectionIds,
        public string $actorId,
    ) {}
}
