<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\StartDraftInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Events\DraftStarted;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\DocumentCloneService;
use Studeo\Content\Services\DocumentViewCache;

final class StartDraftAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly DocumentCloneService $cloner,
        private readonly DocumentViewCache $cache,
    ) {}

    public function __invoke(StartDraftInput $input, string $actorId): Document
    {
        $this->authorize($actorId, $input);
        $this->validator->validateDocumentTarget($input->documentable_type, $input->documentable_id, $input->blueprint_key);

        return DB::transaction(fn (): Document => $this->startWithinTransaction($input, $actorId));
    }

    private function authorize(string $actorId, StartDraftInput $input): void
    {
        $subject = [
            'documentable_type' => $input->documentable_type,
            'documentable_id' => $input->documentable_id,
        ];
        $context = new ContentAuthorizationContext($actorId, ContentAbility::DocumentCreate, $subject);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to start content drafts.');
        }
    }

    private function startWithinTransaction(StartDraftInput $input, string $actorId): Document
    {
        $documents = Document::query()
            ->forDocumentable($input->documentable_type, $input->documentable_id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $existingDraft = $documents->first(static fn (Document $document): bool => $document->isDraft());

        if ($existingDraft !== null) {
            return $existingDraft;
        }

        $published = $documents->first(static fn (Document $document): bool => $document->isPublished());

        return $this->createDraftFromPublished($input, $published, $actorId);
    }

    private function createDraftFromPublished(StartDraftInput $input, ?Document $published, string $actorId): Document
    {
        $draft = Document::query()->create([
            'documentable_type' => $input->documentable_type,
            'documentable_id' => $input->documentable_id,
            'state' => DocumentState::Draft->value,
            'blueprint_key' => $input->blueprint_key ?? $published?->blueprint_key,
            'version' => 1,
            'published_at' => null,
        ]);

        if ($published !== null) {
            $this->cloner->cloneTree($published, $draft);
        }

        $this->cache->scheduleInvalidation($draft->documentable_type, $draft->documentable_id, DocumentState::Draft);
        $this->dispatchStartedEvent($draft, $published, $actorId);

        return $draft;
    }

    private function dispatchStartedEvent(Document $draft, ?Document $published, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new DraftStarted(
            draftDocumentId: $draft->id,
            sourcePublishedDocumentId: $published?->id,
            documentableType: $draft->documentable_type,
            documentableId: $draft->documentable_id,
            clonedFromPublished: $published !== null,
            actorId: $actorId,
        )));
    }
}
