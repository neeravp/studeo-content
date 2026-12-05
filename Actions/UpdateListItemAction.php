<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\UpdateListItemInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ListItemUpdated;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Services\BlueprintFieldGuard;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\ListItemHierarchyValidator;
use Studeo\Content\Services\ListItemOrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class UpdateListItemAction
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
        ListItem $item,
        UpdateListItemInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): ListItem {
        $this->authorize($actorId, $item);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanEditContent();

        $provided = $this->extractProvidedFields($input);
        $this->validator->validateListItemFields($provided, partial: true);

        return DB::transaction(fn (): ListItem => $this->updateWithinTransaction($item, $input, $provided, $actorId));
    }

    private function authorize(string $actorId, ListItem $item): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::BlockUpdate, $item);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update list items.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractProvidedFields(UpdateListItemInput $input): array
    {
        return array_filter(
            $input->toArray(),
            static fn (mixed $value, string $field): bool => $input->has($field),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    private function updateWithinTransaction(
        ListItem $item,
        UpdateListItemInput $input,
        array $provided,
        string $actorId,
    ): ListItem {
        $locked = ListItem::query()->whereKey($item->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw ContentNotFoundException::listItem();
        }

        $this->fieldGuard->assertListItemFieldsAllowed($locked, $provided);

        $previousParentId = $locked->parent_id;
        $reparented = $this->applyReparentIfNeeded($locked, $input);
        $locked->fill(array_diff_key($provided, ['parent_id' => true]));

        if ($this->hasNoChanges($reparented, $locked)) {
            return $locked;
        }

        return $this->persistAndDispatch($locked, $reparented, $previousParentId, $actorId);
    }

    private function applyReparentIfNeeded(ListItem $locked, UpdateListItemInput $input): bool
    {
        if (! $this->isReparenting($input, $locked)) {
            return false;
        }

        $this->hierarchy->assertValidParent($locked->list_block_id, $input->parent_id, $locked->id);
        $newSiblings = $this->ordering->lockListItemIds($locked->list_block_id, $input->parent_id);
        $locked->parent_id = $input->parent_id;
        $locked->position = count($newSiblings);

        return true;
    }

    private function isReparenting(UpdateListItemInput $input, ListItem $locked): bool
    {
        return $input->has('parent_id') && $input->parent_id !== $locked->parent_id;
    }

    private function hasNoChanges(bool $reparented, ListItem $locked): bool
    {
        return ! $reparented && ! $locked->isDirty();
    }

    private function persistAndDispatch(
        ListItem $locked,
        bool $reparented,
        ?int $previousParentId,
        string $actorId,
    ): ListItem {
        $blockId = $this->guard->blockIdForListBlock($locked->list_block_id);
        $documentId = $this->guard->documentIdForBlock($blockId);

        $locked->save();
        $this->compactOldParentIfMoved($locked->list_block_id, $reparented, $previousParentId);
        $this->guard->incrementDocumentVersion($documentId);
        $this->dispatchUpdatedEvent($locked, $blockId, $documentId, $actorId);

        return $locked;
    }

    private function compactOldParentIfMoved(int $listBlockId, bool $reparented, ?int $previousParentId): void
    {
        if ($reparented) {
            $this->ordering->compactListItems($listBlockId, $previousParentId);
        }
    }

    private function dispatchUpdatedEvent(ListItem $locked, int $blockId, int $documentId, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ListItemUpdated(
            listItemId: $locked->id,
            listBlockId: $locked->list_block_id,
            blockId: $blockId,
            documentId: $documentId,
            parentId: $locked->parent_id,
            actorId: $actorId,
        )));
    }
}
