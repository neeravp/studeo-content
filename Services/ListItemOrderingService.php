<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Studeo\Content\Models\ListItem;

final class ListItemOrderingService
{
    public function __construct(
        private readonly ListItemHierarchyValidator $hierarchy = new ListItemHierarchyValidator,
        private readonly PartitionOrderValidator $validator = new PartitionOrderValidator,
    ) {}

    /**
     * @return list<int>
     */
    public function lockListItemIds(int $listBlockId, ?int $parentId): array
    {
        return array_keys($this->lockListItemPositions($listBlockId, $parentId));
    }

    /**
     * @param  list<int>  $existingIds
     */
    public function placeListItem(int $listBlockId, ?int $parentId, int $itemId, array $existingIds, ?int $position): void
    {
        if ($this->appendsAtEnd($position, count($existingIds))) {
            return;
        }

        $sequence = $this->validator->spliceInsertedId($existingIds, $itemId, $position);
        $this->applyListItemPositions($listBlockId, $parentId, $sequence);
    }

    public function compactListItems(int $listBlockId, ?int $parentId): void
    {
        $rows = $this->lockListItemPositions($listBlockId, $parentId);
        $orderedIds = array_keys($rows);

        if (! $this->validator->hasDensePositions($rows, $orderedIds)) {
            $this->applyListItemPositions($listBlockId, $parentId, $orderedIds);
        }
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorderListItems(int $listBlockId, ?int $targetParentId, array $orderedIds): bool
    {
        $this->hierarchy->assertParentInList($listBlockId, $targetParentId);
        $items = $this->lockListBlockItems($listBlockId);
        /** @var array<int, int> $targetRows */
        $targetRows = $items->filter(static fn (ListItem $item): bool => $item->parent_id === $targetParentId)->pluck('position', 'id')->all();
        /** @var list<int> $allIds */
        $allIds = array_values($items->pluck('id')->all());
        $this->validator->assertCrossPartitionTarget($allIds, array_keys($targetRows), $orderedIds, 'list item', 'list block');
        $sourceParents = $this->collectMovedSourceParents($items, $orderedIds, $targetParentId);

        if ($this->isNoOpReorder($sourceParents, $targetRows, $orderedIds)) {
            return false;
        }

        return $this->applyCrossParentReorder($listBlockId, $items, $targetParentId, $orderedIds, $sourceParents);
    }

    /**
     * @param  Collection<int, ListItem>  $items
     * @param  list<int>  $orderedIds
     * @param  array<int|string, int|null>  $sourceParents
     */
    private function applyCrossParentReorder(
        int $listBlockId,
        Collection $items,
        ?int $targetParentId,
        array $orderedIds,
        array $sourceParents,
    ): bool {
        $this->assertMovedItemsValid($listBlockId, $items, $orderedIds, $targetParentId);
        $this->applyListItemPositions($listBlockId, $targetParentId, $orderedIds);

        foreach ($sourceParents as $parentId) {
            $this->compactListItems($listBlockId, $parentId);
        }

        return true;
    }

    /**
     * @return array<int, int>
     */
    private function lockListItemPositions(int $listBlockId, ?int $parentId): array
    {
        /** @var array<int, int> $rows */
        $rows = ListItem::query()
            ->where('list_block_id', $listBlockId)
            ->when(
                $parentId === null,
                static fn (Builder $query): Builder => $query->whereNull('parent_id'),
                static fn (Builder $query): Builder => $query->where('parent_id', $parentId),
            )
            ->ordered()
            ->lockForUpdate()
            ->pluck('position', 'id')
            ->all();

        return $rows;
    }

    /**
     * @return Collection<int, ListItem>
     */
    private function lockListBlockItems(int $listBlockId): Collection
    {
        return ListItem::query()
            ->where('list_block_id', $listBlockId)
            ->ordered()
            ->lockForUpdate()
            ->get(['id', 'parent_id', 'position'])
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, ListItem>  $items
     * @param  list<int>  $orderedIds
     * @return array<int|string, int|null>
     */
    private function collectMovedSourceParents(Collection $items, array $orderedIds, ?int $targetParentId): array
    {
        /** @var array<int|string, int|null> $sources */
        $sources = [];

        foreach ($orderedIds as $itemId) {
            $this->appendSourceParent($sources, $items->get($itemId), $targetParentId);
        }

        return $sources;
    }

    /**
     * @param  array<int|string, int|null>  $sources
     */
    private function appendSourceParent(array &$sources, ?ListItem $item, ?int $targetParentId): void
    {
        if ($this->hasDifferentParent($item, $targetParentId)) {
            /** @var ListItem $item */
            $key = $item->parent_id === null ? 'root' : (string) $item->parent_id;
            $sources[$key] = $item->parent_id;
        }
    }

    /**
     * @param  array<int|string, int|null>  $sourceParents
     * @param  array<int, int>  $targetRows
     * @param  list<int>  $orderedIds
     */
    private function isNoOpReorder(array $sourceParents, array $targetRows, array $orderedIds): bool
    {
        return $sourceParents === [] && $this->validator->hasDensePositions($targetRows, $orderedIds);
    }

    /**
     * @param  Collection<int, ListItem>  $items
     * @param  list<int>  $orderedIds
     */
    private function assertMovedItemsValid(int $listBlockId, Collection $items, array $orderedIds, ?int $targetParentId): void
    {
        foreach ($orderedIds as $itemId) {
            $this->assertItemValidIfMoved($listBlockId, $items->get($itemId), $targetParentId);
        }
    }

    private function assertItemValidIfMoved(int $listBlockId, ?ListItem $item, ?int $targetParentId): void
    {
        if ($this->hasDifferentParent($item, $targetParentId)) {
            /** @var ListItem $item */
            $this->hierarchy->assertValidParent($listBlockId, $targetParentId, $item->id);
        }
    }

    private function appendsAtEnd(?int $position, int $existingCount): bool
    {
        return $position === null || $position >= $existingCount;
    }

    private function hasDifferentParent(?ListItem $item, ?int $targetParentId): bool
    {
        return $item !== null && $item->parent_id !== $targetParentId;
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function applyListItemPositions(int $listBlockId, ?int $parentId, array $orderedIds): void
    {
        foreach ($orderedIds as $position => $itemId) {
            ListItem::query()->where('list_block_id', $listBlockId)->whereKey($itemId)->update([
                'parent_id' => $parentId,
                'position' => $position,
            ]);
        }
    }
}
