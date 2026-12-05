<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\BlockDeleted;
use Studeo\Content\Models\Block;
use Studeo\Content\Services\BlockOrderingService;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\MediaReferenceCleanupService;
use Studeo\Content\Support\ContentCapabilities;

final class DeleteBlockAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly BlockOrderingService $ordering,
        private readonly ContentMutationGuard $guard,
        private readonly MediaReferenceCleanupService $mediaCleanup,
    ) {}

    public function __invoke(
        Block $block,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $block);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanDeleteBlocks();

        return DB::transaction(fn (): bool => $this->deleteWithinTransaction($block, $actorId));
    }

    private function authorize(string $actorId, Block $block): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockDelete, $block);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete content blocks.');
        }
    }

    private function deleteWithinTransaction(Block $block, string $actorId): bool
    {
        $locked = Block::query()->whereKey($block->id)->lockForUpdate()->first();

        if ($locked === null) {
            return false;
        }

        $this->purgeAndCompact($locked, $actorId);

        return true;
    }

    private function purgeAndCompact(Block $locked, string $actorId): void
    {
        $documentId = $this->guard->documentIdForArticle($locked->article_id);
        $event = new BlockDeleted($locked->id, $locked->article_id, $documentId, $locked->type, $locked->slot, $locked->key, $actorId);
        $mediaSnapshot = $this->mediaCleanup->snapshotForBlock($locked->id);

        $locked->delete();
        $this->ordering->compactBlocks($event->articleId, $event->slot);
        $this->guard->incrementDocumentVersion($documentId);
        $this->mediaCleanup->scheduleCleanup($mediaSnapshot);
        DB::afterCommit(fn () => $this->events->dispatch($event));
    }
}
