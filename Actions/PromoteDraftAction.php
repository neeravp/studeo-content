<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\PromoteDraftInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Events\DocumentPublished;
use Studeo\Content\Exceptions\StateConflictException;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\DocumentCloneService;
use Studeo\Content\Services\DocumentViewCache;
use Studeo\Content\Services\MediaReferenceCleanupService;

final class PromoteDraftAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly DocumentCloneService $cloner,
        private readonly MediaReferenceCleanupService $mediaCleanup,
        private readonly DocumentViewCache $cache,
    ) {}

    public function __invoke(PromoteDraftInput $input, string $actorId): Document
    {
        $this->authorize($actorId, $input);
        $this->validator->validateDocumentTarget($input->documentable_type, $input->documentable_id);

        return DB::transaction(fn (): Document => $this->promoteWithinTransaction($input, $actorId));
    }

    private function authorize(string $actorId, PromoteDraftInput $input): void
    {
        $subject = [
            'documentable_type' => $input->documentable_type,
            'documentable_id' => $input->documentable_id,
        ];
        $context = new ContentAuthorizationContext($actorId, ContentAbility::DocumentPublish, $subject);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to publish content documents.');
        }
    }

    private function promoteWithinTransaction(PromoteDraftInput $input, string $actorId): Document
    {
        $documents = Document::query()
            ->forDocumentable($input->documentable_type, $input->documentable_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $draft = $documents->first(static fn (Document $document): bool => $document->isDraft());

        if ($draft === null) {
            throw StateConflictException::draftNotFound($input->documentable_type, $input->documentable_id);
        }

        $published = $documents->first(static fn (Document $document): bool => $document->isPublished());
        $publishedAt = $input->published_at ?? now();

        return $published === null
            ? $this->publishInitialDocument($draft, $publishedAt, $actorId)
            : $this->replacePublishedDocument($draft, $published, $publishedAt, $actorId);
    }

    private function publishInitialDocument(Document $draft, Carbon $publishedAt, string $actorId): Document
    {
        $promotedFromDraftId = $draft->id;
        $published = Document::query()->create([
            'documentable_type' => $draft->documentable_type,
            'documentable_id' => $draft->documentable_id,
            'state' => DocumentState::Published->value,
            'blueprint_key' => $draft->blueprint_key,
            'version' => 1,
            'published_at' => $publishedAt,
        ]);

        $this->cloner->cloneTree($draft, $published);
        $draft->delete();
        $this->cache->scheduleInvalidationForBothStates($published->documentable_type, $published->documentable_id);
        $this->dispatchPublishedEvent($published, $promotedFromDraftId, $actorId);

        return $published;
    }

    private function replacePublishedDocument(
        Document $draft,
        Document $published,
        Carbon $publishedAt,
        string $actorId,
    ): Document {
        $promotedFromDraftId = $draft->id;
        $outgoingMedia = $this->mediaCleanup->snapshotForDocument($published->id);

        $this->replacePublishedTree($draft, $published, $publishedAt);
        $draft->delete();
        $this->mediaCleanup->scheduleCleanup($outgoingMedia);
        $this->cache->scheduleInvalidationForBothStates($published->documentable_type, $published->documentable_id);
        $this->dispatchPublishedEvent($published, $promotedFromDraftId, $actorId);

        return $published;
    }

    private function replacePublishedTree(Document $draft, Document $published, Carbon $publishedAt): void
    {
        Section::query()->where('document_id', $published->id)->delete();
        $this->cloner->cloneTree($draft, $published);

        $published->forceFill([
            'blueprint_key' => $draft->blueprint_key ?? $published->blueprint_key,
            'version' => $published->version + 1,
            'published_at' => $publishedAt,
        ])->save();
    }

    private function dispatchPublishedEvent(Document $published, int $promotedFromDraftId, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new DocumentPublished(
            publishedDocumentId: $published->id,
            promotedFromDraftId: $promotedFromDraftId,
            documentableType: $published->documentable_type,
            documentableId: $published->documentable_id,
            version: $published->version,
            publishedAt: $published->published_at?->toIso8601String(),
            actorId: $actorId,
        )));
    }
}
