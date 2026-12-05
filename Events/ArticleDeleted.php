<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class ArticleDeleted
{
    public function __construct(
        public int $articleId,
        public int $sectionId,
        public int $documentId,
        public ?string $key,
        public string $actorId,
    ) {}
}
