<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class DocumentPublished
{
    public function __construct(
        public int $publishedDocumentId,
        public int $promotedFromDraftId,
        public string $documentableType,
        public string $documentableId,
        public int $version,
        public ?string $publishedAt,
        public string $actorId,
    ) {}
}
