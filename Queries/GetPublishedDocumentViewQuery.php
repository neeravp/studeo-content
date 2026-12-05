<?php

declare(strict_types=1);

namespace Studeo\Content\Queries;

use Studeo\Content\DocumentView;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\DocumentEmbedResolver;
use Studeo\Content\Services\DocumentViewAssembler;
use Studeo\Content\Services\DocumentViewCache;

final class GetPublishedDocumentViewQuery
{
    public function __construct(
        private readonly DocumentViewCache $cache,
        private readonly DocumentViewAssembler $assembler,
        private readonly DocumentEmbedResolver $embedResolver,
    ) {}

    public function __invoke(
        string $documentableType,
        string $documentableId,
        bool $includeHidden = false,
    ): ?DocumentView {
        $view = $this->cache->remember(
            $documentableType,
            $documentableId,
            DocumentState::Published,
            $includeHidden,
            fn (): ?DocumentView => $this->loadPublished($documentableType, $documentableId, $includeHidden),
        );

        return $view === null ? null : $this->embedResolver->resolve($view);
    }

    private function loadPublished(string $documentableType, string $documentableId, bool $includeHidden): ?DocumentView
    {
        $document = Document::query()
            ->forDocumentable($documentableType, $documentableId)
            ->published()
            ->first();

        if ($document === null) {
            return null;
        }

        return $this->assembler->assemble($document, $includeHidden);
    }
}
