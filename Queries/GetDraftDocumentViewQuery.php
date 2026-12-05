<?php

declare(strict_types=1);

namespace Studeo\Content\Queries;

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\DocumentView;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\DocumentEmbedResolver;
use Studeo\Content\Services\DocumentViewAssembler;
use Studeo\Content\Services\DocumentViewCache;

final class GetDraftDocumentViewQuery
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly DocumentViewCache $cache,
        private readonly DocumentViewAssembler $assembler,
        private readonly DocumentEmbedResolver $embedResolver,
    ) {}

    public function __invoke(
        string $documentableType,
        string $documentableId,
        string $actorId,
        bool $includeHidden = true,
    ): ?DocumentView {
        $this->authorize($actorId, $documentableType, $documentableId);

        $view = $this->cache->remember(
            $documentableType,
            $documentableId,
            DocumentState::Draft,
            $includeHidden,
            fn (): ?DocumentView => $this->loadDraft($documentableType, $documentableId, $includeHidden),
        );

        return $view === null ? null : $this->embedResolver->resolve($view);
    }

    private function authorize(string $actorId, string $documentableType, string $documentableId): void
    {
        $context = new ContentAuthorizationContext(
            $actorId,
            ContentAbility::DocumentViewDraft,
            [
                'documentable_type' => $documentableType,
                'documentable_id' => $documentableId,
            ],
        );

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to view draft content documents.');
        }
    }

    private function loadDraft(string $documentableType, string $documentableId, bool $includeHidden): ?DocumentView
    {
        $document = Document::query()
            ->forDocumentable($documentableType, $documentableId)
            ->draft()
            ->first();

        if ($document === null) {
            return null;
        }

        return $this->assembler->assemble($document, $includeHidden);
    }
}
