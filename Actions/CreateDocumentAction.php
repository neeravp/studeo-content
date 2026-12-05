<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Events\DocumentCreated;
use Studeo\Content\Exceptions\StateConflictException;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\DocumentViewCache;

final class CreateDocumentAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly DocumentViewCache $cache,
    ) {}

    public function __invoke(CreateDocumentInput $input, string $actorId): Document
    {
        $this->authorize($actorId, $input);
        $this->validator->validateDocumentInput($input);

        return DB::transaction(fn (): Document => $this->createWithinTransaction($input, $actorId));
    }

    private function authorize(string $actorId, CreateDocumentInput $input): void
    {
        $subject = [
            'documentable_type' => $input->documentable_type,
            'documentable_id' => $input->documentable_id,
        ];
        $context = new ContentAuthorizationContext($actorId, ContentAbility::DocumentCreate, $subject);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create content documents.');
        }
    }

    private function createWithinTransaction(CreateDocumentInput $input, string $actorId): Document
    {
        $this->guardUniqueState($input);

        $document = Document::query()->create([
            'documentable_type' => $input->documentable_type,
            'documentable_id' => $input->documentable_id,
            'state' => $input->state->value,
            'blueprint_key' => $input->blueprint_key,
            'version' => 1,
            'published_at' => $this->resolvePublishedAt($input),
        ]);

        $this->cache->scheduleInvalidation($document->documentable_type, $document->documentable_id, $document->state);
        $this->dispatchCreatedEvent($document, $actorId);

        return $document;
    }

    private function guardUniqueState(CreateDocumentInput $input): void
    {
        $exists = Document::query()
            ->forDocumentable($input->documentable_type, $input->documentable_id)
            ->where('state', $input->state->value)
            ->lockForUpdate()
            ->exists();

        if ($exists) {
            throw StateConflictException::documentAlreadyExists(
                $input->documentable_type,
                $input->documentable_id,
                $input->state,
            );
        }
    }

    private function resolvePublishedAt(CreateDocumentInput $input): ?Carbon
    {
        if ($input->state === DocumentState::Draft) {
            return null;
        }

        return $input->published_at ?? now();
    }

    private function dispatchCreatedEvent(Document $document, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new DocumentCreated(
            documentId: $document->id,
            documentableType: $document->documentable_type,
            documentableId: $document->documentable_id,
            state: $document->state,
            blueprintKey: $document->blueprint_key,
            version: $document->version,
            actorId: $actorId,
        )));
    }
}
