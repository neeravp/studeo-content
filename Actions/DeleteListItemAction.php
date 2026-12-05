<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ListItemDeleted;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\ListItemOrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class DeleteListItemAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ListItemOrderingService $ordering,
        private readonly ContentMutationGuard $guard,
    ) {}

    public function __invoke(
        ListItem $item,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $item);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanEditContent();

        return DB::transaction(fn (): bool => $this->deleteWithinTransaction($item, $actorId));
    }

    private function authorize(string $actorId, ListItem $item): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockUpdate, $item);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete list items.');
        }
    }

    private function deleteWithinTransaction(ListItem $item, string $actorId): bool
    {
        $locked = ListItem::query()->whereKey($item->id)->lockForUpdate()->first();

        if ($locked === null) {
            return false;
        }

        $this->purgeAndCompact($locked, $actorId);

        return true;
    }

    private function purgeAndCompact(ListItem $locked, string $actorId): void
    {
        $blockId = $this->guard->blockIdForListBlock($locked->list_block_id);
        $documentId = $this->guard->documentIdForBlock($blockId);
        $event = new ListItemDeleted($locked->id, $locked->list_block_id, $blockId, $documentId, $locked->parent_id, $actorId);

        $locked->delete();
        $this->ordering->compactListItems($event->listBlockId, $event->parentId);
        $this->guard->incrementDocumentVersion($documentId);
        DB::afterCommit(fn () => $this->events->dispatch($event));
    }
}
