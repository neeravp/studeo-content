<?php

declare(strict_types=1);

namespace Studeo\Content\Events;

use Studeo\Content\Enums\DocumentState;

final readonly class DocumentDeleted
{
    public function __construct(
        public int $documentId,
        public string $documentableType,
        public string $documentableId,
        public DocumentState $state,
        public string $actorId,
    ) {}
}
