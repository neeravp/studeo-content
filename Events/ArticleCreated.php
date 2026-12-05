<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class ArticleCreated
{
    public function __construct(
        public int $articleId,
        public int $sectionId,
        public int $documentId,
        public ?string $key,
        public int $position,
        public string $actorId,
    ) {}
}
