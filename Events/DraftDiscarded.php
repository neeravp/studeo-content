<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class DraftDiscarded
{
    public function __construct(
        public int $discardedDraftId,
        public ?int $publishedDocumentId,
        public string $documentableType,
        public string $documentableId,
        public string $actorId,
    ) {}
}
