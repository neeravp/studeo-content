<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

final readonly class DraftStarted
{
    public function __construct(
        public int $draftDocumentId,
        public ?int $sourcePublishedDocumentId,
        public string $documentableType,
        public string $documentableId,
        public bool $clonedFromPublished,
        public string $actorId,
    ) {}
}
