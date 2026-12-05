<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\DiscardDraftInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Events\DraftDiscarded;
use Studeo\Content\Exceptions\StateConflictException;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\DocumentViewCache;
use Studeo\Content\Services\MediaReferenceCleanupService;

final class DiscardDraftAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly MediaReferenceCleanupService $mediaCleanup,
        private readonly DocumentViewCache $cache,
    ) {}

    public function __invoke(DiscardDraftInput|Document $target, string $actorId): bool
    {
        $this->authorize($actorId, $target);
        $this->validateTarget($target);

        return DB::transaction(fn (): bool => $this->discardWithinTransaction($target, $actorId));
    }

    private function authorize(string $actorId, DiscardDraftInput|Document $target): void
    {
        $subject = $target instanceof Document
            ? $target
            : ['documentable_type' => $target->documentable_type, 'documentable_id' => $target->documentable_id];
        $context = new ContentAuthorizationContext($actorId, ContentAbility::DocumentDiscardDraft, $subject);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to discard content drafts.');
        }
    }

    private function validateTarget(DiscardDraftInput|Document $target): void
    {
        if ($target instanceof DiscardDraftInput) {
            $this->validator->validateDocumentTarget($target->documentable_type, $target->documentable_id);

            return;
        }

        if (! $target->isDraft()) {
            throw StateConflictException::unexpectedState(DocumentState::Draft, $target->state);
        }
    }

    private function discardWithinTransaction(DiscardDraftInput|Document $target, string $actorId): bool
    {
        $documents = $this->lockDocumentFamily($target);
        $published = $documents->first(static fn (Document $document): bool => $document->isPublished());
        $draft = $this->resolveLockedDraft($target, $documents);

        if ($draft === null) {
            return false;
        }

        $this->deleteDraftAndDispatch($draft, $published, $actorId);

        return true;
    }

    /**
     * @return Collection<int, Document>
     */
    private function lockDocumentFamily(DiscardDraftInput|Document $target): Collection
    {
        return Document::query()
            ->forDocumentable($target->documentable_type, $target->documentable_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * @param  Collection<int, Document>  $documents
     */
    private function resolveLockedDraft(DiscardDraftInput|Document $target, Collection $documents): ?Document
    {
        if ($target instanceof Document) {
            return $this->resolveLockedDraftByModel($target, $documents);
        }

        $draft = $documents->first(static fn (Document $document): bool => $document->isDraft());

        if ($draft === null) {
            throw StateConflictException::draftNotFound($target->documentable_type, $target->documentable_id);
        }

        return $draft;
    }

    /**
     * @param  Collection<int, Document>  $documents
     */
    private function resolveLockedDraftByModel(Document $target, Collection $documents): ?Document
    {
        $locked = $documents->first(static fn (Document $document): bool => $document->id === $target->id);

        if ($locked === null) {
            return null;
        }

        if (! $locked->isDraft()) {
            throw StateConflictException::unexpectedState(DocumentState::Draft, $locked->state);
        }

        return $locked;
    }

    private function deleteDraftAndDispatch(Document $draft, ?Document $published, string $actorId): void
    {
        $draftId = $draft->id;
        $documentableType = $draft->documentable_type;
        $documentableId = $draft->documentable_id;
        $mediaSnapshot = $this->mediaCleanup->snapshotForDocument($draftId);

        $draft->delete();
        $this->mediaCleanup->scheduleCleanup($mediaSnapshot);
        $this->cache->scheduleInvalidation($documentableType, $documentableId, DocumentState::Draft);
        $this->dispatchDiscardedEvent($draftId, $published?->id, $documentableType, $documentableId, $actorId);
    }

    private function dispatchDiscardedEvent(
        int $discardedDraftId,
        ?int $publishedDocumentId,
        string $documentableType,
        string $documentableId,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new DraftDiscarded(
            discardedDraftId: $discardedDraftId,
            publishedDocumentId: $publishedDocumentId,
            documentableType: $documentableType,
            documentableId: $documentableId,
            actorId: $actorId,
        )));
    }
}
