<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

use Studeo\Content\Enums\DocumentState;

final readonly class DocumentBlueprintSynced
{
    public function __construct(
        public int $documentId,
        public string $blueprintKey,
        public DocumentState $state,
        public int $createdSections,
        public int $createdArticles,
        public int $createdBlocks,
        public int $orphanedSectionsCount,
        public int $orphanedArticlesCount,
        public int $orphanedBlocksCount,
        public int $version,
        public string $actorId,
    ) {}
}
