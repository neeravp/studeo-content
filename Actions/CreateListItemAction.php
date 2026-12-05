<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ListItemCreated;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Services\BlueprintFieldGuard;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\ListItemHierarchyValidator;
use Studeo\Content\Services\ListItemOrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class CreateListItemAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly ListItemHierarchyValidator $hierarchy,
        private readonly ListItemOrderingService $ordering,
        private readonly BlueprintFieldGuard $fieldGuard,
    ) {}

    public function __invoke(
        ListBlock $listBlock,
        CreateListItemInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): ListItem {
        $this->authorize($actorId, $listBlock);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanEditContent();
        $this->validator->validateListItemFields($input->toArray());

        return DB::transaction(fn (): ListItem => $this->createWithinTransaction($listBlock, $input, $actorId));
    }

    private function authorize(string $actorId, ListBlock $listBlock): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockUpdate, $listBlock);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create list items.');
        }
    }

    private function createWithinTransaction(ListBlock $listBlock, CreateListItemInput $input, string $actorId): ListItem
    {
        $blockId = $this->guard->blockIdForListBlock($listBlock->id);
        $documentId = $this->guard->documentIdForBlock($blockId);
        $this->validateNewItem($listBlock->id, $input);

        $existingIds = $this->ordering->lockListItemIds($listBlock->id, $input->parent_id);
        $item = $this->persistListItem($listBlock->id, $input, count($existingIds));
        $this->ordering->placeListItem($listBlock->id, $input->parent_id, $item->id, $existingIds, $input->position);
        $this->guard->incrementDocumentVersion($documentId);

        return $this->finalizeCreatedItem($item, $blockId, $documentId, $actorId);
    }

    private function validateNewItem(int $listBlockId, CreateListItemInput $input): void
    {
        $this->hierarchy->assertValidParent($listBlockId, $input->parent_id);
        $this->fieldGuard->assertNewListItemFieldsAllowed($listBlockId, $input->toArray());
    }

    private function persistListItem(int $listBlockId, CreateListItemInput $input, int $position): ListItem
    {
        return ListItem::query()->create([
            'list_block_id' => $listBlockId,
            'parent_id' => $input->parent_id,
            'position' => $position,
            'label' => $input->label,
            'body' => $input->body,
            'url' => $input->url,
            'icon' => $input->icon,
        ]);
    }

    private function finalizeCreatedItem(ListItem $item, int $blockId, int $documentId, string $actorId): ListItem
    {
        $fresh = $item->fresh() ?? $item;

        DB::afterCommit(fn () => $this->events->dispatch(new ListItemCreated(
            listItemId: $fresh->id,
            listBlockId: $fresh->list_block_id,
            blockId: $blockId,
            documentId: $documentId,
            parentId: $fresh->parent_id,
            position: $fresh->position,
            actorId: $actorId,
        )));

        return $fresh;
    }
}
