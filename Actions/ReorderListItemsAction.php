<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\ReorderListItemsInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ListItemsReordered;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\ListItemOrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class ReorderListItemsAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ListItemOrderingService $ordering,
        private readonly ContentMutationGuard $guard,
    ) {}

    public function __invoke(
        ListBlock $listBlock,
        ReorderListItemsInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $listBlock);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanEditContent();

        return DB::transaction(fn (): bool => $this->reorderWithinTransaction($listBlock, $input, $actorId));
    }

    private function authorize(string $actorId, ListBlock $listBlock): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockUpdate, $listBlock);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to reorder list items.');
        }
    }

    private function reorderWithinTransaction(ListBlock $listBlock, ReorderListItemsInput $input, string $actorId): bool
    {
        $blockId = $this->guard->blockIdForListBlock($listBlock->id);
        $documentId = $this->guard->documentIdForBlock($blockId);
        $changed = $this->ordering->reorderListItems($listBlock->id, $input->parent_id, $input->item_ids);

        if (! $changed) {
            return false;
        }

        $this->guard->incrementDocumentVersion($documentId);
        $this->dispatchReorderedEvent($listBlock->id, $blockId, $documentId, $input->parent_id, $input->item_ids, $actorId);

        return true;
    }

    /**
     * @param  list<int>  $itemIds
     */
    private function dispatchReorderedEvent(
        int $listBlockId,
        int $blockId,
        int $documentId,
        ?int $parentId,
        array $itemIds,
        string $actorId,
    ): void {
        DB::afterCommit(fn () => $this->events->dispatch(new ListItemsReordered(
            listBlockId: $listBlockId,
            blockId: $blockId,
            documentId: $documentId,
            parentId: $parentId,
            itemIds: $itemIds,
            actorId: $actorId,
        )));
    }
}
