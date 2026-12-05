<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class RepeatableArticleStamped
{
    public function __construct(
        public int $articleId,
        public int $sectionId,
        public int $documentId,
        public string $blueprintKey,
        public string $sectionKey,
        public ?string $articleKey,
        public int $position,
        public int $createdBlocks,
        public string $actorId,
    ) {}
}
