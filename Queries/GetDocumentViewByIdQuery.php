<?php

declare(strict_types=1);

namespace Studeo\Content\Queries;

use Illuminate\Auth\Access\AuthorizationException;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\DocumentView;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\DocumentEmbedResolver;
use Studeo\Content\Services\DocumentViewAssembler;
use Studeo\Content\Services\DocumentViewCache;

final class GetDocumentViewByIdQuery
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly DocumentViewCache $cache,
        private readonly DocumentViewAssembler $assembler,
        private readonly DocumentEmbedResolver $embedResolver,
    ) {}

    public function __invoke(int $documentId, ?string $actorId = null, ?bool $includeHidden = null): ?DocumentView
    {
        $document = Document::query()->whereKey($documentId)->first();

        if ($document === null) {
            return null;
        }

        if ($document->isDraft()) {
            $this->authorizeDraft($document, $actorId);
        }

        return $this->loadCachedView($document, $includeHidden ?? $document->isDraft());
    }

    private function authorizeDraft(Document $document, ?string $actorId): void
    {
        if ($this->isMissingActor($actorId)) {
            throw new AuthorizationException('An actor identifier is required to view draft content documents.');
        }

        /** @var non-empty-string $actorId */
        $context = new ContentAuthorizationContext($actorId, ContentAbility::DocumentViewDraft, $document);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to view draft content documents.');
        }
    }

    /**
     * @phpstan-assert-if-false non-empty-string $actorId
     */
    private function isMissingActor(?string $actorId): bool
    {
        return $actorId === null || $actorId === '';
    }

    private function loadCachedView(Document $document, bool $includeHidden): DocumentView
    {
        $view = $this->cache->remember(
            $document->documentable_type,
            $document->documentable_id,
            $document->state,
            $includeHidden,
            fn (): DocumentView => $this->assembler->assemble($document, $includeHidden),
        );

        return $this->embedResolver->resolve($view ?? $this->assembler->assemble($document, $includeHidden));
    }
}
