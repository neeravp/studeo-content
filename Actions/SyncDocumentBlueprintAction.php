<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\BlueprintSyncResultData;
use Studeo\Content\Data\SyncDocumentBlueprintInput;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\DocumentBlueprintSynced;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Models\Document;
use Studeo\Content\Services\BlueprintBlockMaterializer;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Services\BlueprintSyncService;
use Studeo\Content\Services\DocumentViewCache;

final class SyncDocumentBlueprintAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlueprintRegistry $registry,
        private readonly BlueprintBlockMaterializer $materializer,
        private readonly BlueprintSyncService $syncService,
        private readonly DocumentViewCache $cache,
    ) {}

    public function __invoke(
        Document $document,
        SyncDocumentBlueprintInput $input,
        string $actorId,
        ?DocumentBlueprint $blueprint = null,
    ): BlueprintSyncResultData {
        $this->authorize($actorId, $document);
        $resolved = $this->resolveBlueprint($document, $input, $blueprint);
        $this->materializer->assertBlueprintBlockTypesExist($resolved);

        return DB::transaction(fn (): BlueprintSyncResultData => $this->syncWithinTransaction($document, $resolved, $actorId));
    }

    private function authorize(string $actorId, Document $document): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::DocumentSyncBlueprint, $document);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to synchronize document blueprints.');
        }
    }

    private function resolveBlueprint(
        Document $document,
        SyncDocumentBlueprintInput $input,
        ?DocumentBlueprint $blueprint,
    ): DocumentBlueprint {
        if ($blueprint !== null) {
            $this->assertBlueprintMatchesInput($input, $blueprint);

            return $blueprint;
        }

        $key = $input->blueprint_key ?? $document->blueprint_key;

        if ($this->isMissingKey($key)) {
            throw InvalidBlueprintException::invalidShape('A blueprint or blueprint_key is required to synchronize a document');
        }

        /** @var non-empty-string $key */
        return $this->registry->get($key);
    }

    private function assertBlueprintMatchesInput(SyncDocumentBlueprintInput $input, DocumentBlueprint $blueprint): void
    {
        if ($this->hasMismatchedKey($input->blueprint_key, $blueprint->key())) {
            throw InvalidBlueprintException::invalidShape(
                "Blueprint key mismatch: expected [{$input->blueprint_key}], got [{$blueprint->key()}]",
            );
        }
    }

    private function syncWithinTransaction(Document $document, DocumentBlueprint $blueprint, string $actorId): BlueprintSyncResultData
    {
        $locked = Document::query()->whereKey($document->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw ContentNotFoundException::document();
        }

        $result = $this->syncService->sync($locked, $blueprint);

        if (! $result->changed) {
            return $result;
        }

        $locked->forceFill(['version' => $locked->version + 1])->save();
        $this->schedulePostCommitEffects($locked, $result, $actorId);

        return $result;
    }

    private function schedulePostCommitEffects(Document $document, BlueprintSyncResultData $result, string $actorId): void
    {
        $this->cache->scheduleInvalidation($document->documentable_type, $document->documentable_id, $document->state);

        DB::afterCommit(fn () => $this->events->dispatch(new DocumentBlueprintSynced(
            documentId: $document->id,
            blueprintKey: $result->blueprintKey,
            state: $document->state,
            createdSections: $result->createdSections,
            createdArticles: $result->createdArticles,
            createdBlocks: $result->createdBlocks,
            orphanedSectionsCount: count($result->orphanedSections),
            orphanedArticlesCount: count($result->orphanedArticles),
            orphanedBlocksCount: count($result->orphanedBlocks),
            version: $document->version,
            actorId: $actorId,
        )));
    }

    /**
     * @phpstan-assert-if-true null|'' $key
     */
    private function isMissingKey(?string $key): bool
    {
        return $key === null || $key === '';
    }

    private function hasMismatchedKey(?string $inputKey, string $blueprintKey): bool
    {
        return $inputKey !== null && $inputKey !== '' && $inputKey !== $blueprintKey;
    }
}
