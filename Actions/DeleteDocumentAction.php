<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Events\DocumentDeleted;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\DocumentViewCache;
use Studeo\Content\Services\MediaReferenceCleanupService;

final class DeleteDocumentAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly MediaReferenceCleanupService $mediaCleanup,
        private readonly DocumentViewCache $cache,
    ) {}

    public function __invoke(Document $document, string $actorId): bool
    {
        $this->authorize($actorId, $document);

        return DB::transaction(fn (): bool => $this->deleteWithinTransaction($document, $actorId));
    }

    private function authorize(string $actorId, Document $document): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::DocumentDelete, $document);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete content documents.');
        }
    }

    private function deleteWithinTransaction(Document $document, string $actorId): bool
    {
        $locked = Document::query()->whereKey($document->id)->lockForUpdate()->first();

        if ($locked === null) {
            return false;
        }

        $this->purgeAndDispatch($locked, $actorId);

        return true;
    }

    private function purgeAndDispatch(Document $locked, string $actorId): void
    {
        $documentId = $locked->id;
        $documentableType = $locked->documentable_type;
        $documentableId = $locked->documentable_id;
        $state = $locked->state;
        $mediaSnapshot = $this->mediaCleanup->snapshotForDocument($documentId);

        $locked->delete();
        $this->schedulePostCommitEffects($documentId, $documentableType, $documentableId, $state, $mediaSnapshot, $actorId);
    }

    /**
     * @param  list<array{media_ref: string, media_preset: string|null}>  $mediaSnapshot
     */
    private function schedulePostCommitEffects(
        int $documentId,
        string $documentableType,
        string $documentableId,
        DocumentState $state,
        array $mediaSnapshot,
        string $actorId,
    ): void {
        $this->mediaCleanup->scheduleCleanup($mediaSnapshot);
        $this->cache->scheduleInvalidation($documentableType, $documentableId, $state);
        $this->dispatchDeletedEvent($documentId, $documentableType, $documentableId, $state, $actorId);
    }

    private function dispatchDeletedEvent(
        int $documentId,
        string $documentableType,
        string $documentableId,
        DocumentState $state,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new DocumentDeleted(
            documentId: $documentId,
            documentableType: $documentableType,
            documentableId: $documentableId,
            state: $state,
            actorId: $actorId,
        )));
    }
}
