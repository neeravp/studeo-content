<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\ReorderBlocksInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\BlocksReordered;
use Studeo\Content\Models\Article;
use Studeo\Content\Services\BlockOrderingService;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Support\ContentCapabilities;

final class ReorderBlocksAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly BlockOrderingService $ordering,
        private readonly ContentMutationGuard $guard,
    ) {}

    public function __invoke(
        Article $article,
        ReorderBlocksInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $article);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanReorderBlocks();
        $this->validator->validateSlot($input->slot);

        return DB::transaction(fn (): bool => $this->reorderWithinTransaction($article, $input, $actorId));
    }

    private function authorize(string $actorId, Article $article): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockReorder, $article);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to reorder content blocks.');
        }
    }

    private function reorderWithinTransaction(Article $article, ReorderBlocksInput $input, string $actorId): bool
    {
        $documentId = $this->guard->documentIdForArticle($article->id);
        $changed = $this->ordering->reorderBlocks($article->id, $input->slot, $input->block_ids);

        if (! $changed) {
            return false;
        }

        $this->guard->incrementDocumentVersion($documentId);
        $this->dispatchReorderedEvent($article->id, $documentId, $input->slot, $input->block_ids, $actorId);

        return true;
    }

    /**
     * @param  list<int>  $blockIds
     */
    private function dispatchReorderedEvent(
        int $articleId,
        int $documentId,
        string $slot,
        array $blockIds,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new BlocksReordered(
            articleId: $articleId,
            documentId: $documentId,
            slot: $slot,
            blockIds: $blockIds,
            actorId: $actorId,
        )));
    }
}
