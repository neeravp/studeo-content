<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\InvalidHierarchyException;
use Studeo\Content\Models\ListItem;

final class ListItemHierarchyValidator
{
    public function assertParentInList(int $listBlockId, ?int $parentId, ?int $itemId = null): void
    {
        if ($parentId === null) {
            return;
        }

        $parent = $this->requireParentItem($parentId);

        if ($parent->list_block_id !== $listBlockId) {
            throw InvalidHierarchyException::crossListParent($itemId ?? 0, $parentId);
        }
    }

    private function requireParentItem(int $parentId): ListItem
    {
        $parent = ListItem::query()->whereKey($parentId)->first(['id', 'list_block_id']);

        if ($parent === null) {
            throw ContentNotFoundException::listItem();
        }

        return $parent;
    }

    public function assertValidParent(int $listBlockId, ?int $parentId, ?int $itemId = null): void
    {
        if ($parentId === null) {
            return;
        }

        if ($this->isSelfReference($parentId, $itemId)) {
            throw InvalidHierarchyException::selfReference($parentId);
        }

        $this->assertParentInList($listBlockId, $parentId, $itemId);
        $this->assertDepthAndAcyclicity($listBlockId, $parentId, $itemId);
    }

    private function assertDepthAndAcyclicity(int $listBlockId, int $parentId, ?int $itemId): void
    {
        $parentMap = $this->loadParentMap($listBlockId);
        $ancestorDepth = $this->walkAncestorDepth($parentId, $parentId, $itemId, $parentMap, [], 0);
        $subtreeHeight = $itemId === null ? 0 : $this->measureSubtreeHeight($itemId, $parentMap);
        $maxDepth = $this->configuredMaxDepth();

        if ($ancestorDepth + 1 + $subtreeHeight > $maxDepth) {
            throw InvalidHierarchyException::maxDepthExceeded($maxDepth);
        }
    }

    private function isSelfReference(int $parentId, ?int $itemId): bool
    {
        return $itemId !== null && $parentId === $itemId;
    }

    /**
     * @return array<int, int|null>
     */
    private function loadParentMap(int $listBlockId): array
    {
        /** @var array<int, int|null> $map */
        $map = ListItem::query()
            ->where('list_block_id', $listBlockId)
            ->pluck('parent_id', 'id')
            ->all();

        return $map;
    }

    /**
     * @param  array<int, int|null>  $parentMap
     * @param  array<int, bool>  $visited
     */
    private function walkAncestorDepth(
        ?int $current,
        int $targetParentId,
        ?int $itemId,
        array $parentMap,
        array $visited,
        int $depth,
    ): int {
        if ($current === null) {
            return $depth;
        }

        if ($this->detectCycle($current, $itemId, $visited)) {
            throw InvalidHierarchyException::cycleDetected($itemId ?? $current, $targetParentId);
        }

        $visited[$current] = true;

        return $this->walkAncestorDepth($parentMap[$current] ?? null, $targetParentId, $itemId, $parentMap, $visited, $depth + 1);
    }

    /**
     * @param  array<int, bool>  $visited
     */
    private function detectCycle(int $current, ?int $itemId, array $visited): bool
    {
        return $current === $itemId || isset($visited[$current]);
    }

    /**
     * @param  array<int, int|null>  $parentMap
     */
    private function measureSubtreeHeight(int $itemId, array $parentMap): int
    {
        $childrenMap = $this->buildChildrenMap($parentMap);

        return $this->maxChildHeight($itemId, $childrenMap, []);
    }

    /**
     * @param  array<int, int|null>  $parentMap
     * @return array<int, list<int>>
     */
    private function buildChildrenMap(array $parentMap): array
    {
        $childrenMap = [];

        foreach ($parentMap as $childId => $parentId) {
            $this->appendChildMapping($childrenMap, $childId, $parentId);
        }

        return $childrenMap;
    }

    /**
     * @param  array<int, list<int>>  $childrenMap
     */
    private function appendChildMapping(array &$childrenMap, int $childId, ?int $parentId): void
    {
        if ($parentId === null) {
            return;
        }

        $childrenMap[$parentId][] = $childId;
    }

    /**
     * @param  array<int, list<int>>  $childrenMap
     * @param  array<int, bool>  $visited
     */
    private function maxChildHeight(int $nodeId, array $childrenMap, array $visited): int
    {
        $children = $childrenMap[$nodeId] ?? [];

        if ($this->isLeafOrVisited($children, $nodeId, $visited)) {
            return 0;
        }

        $visited[$nodeId] = true;
        /** @var non-empty-list<int> $heights */
        $heights = array_map(
            fn (int $childId): int => 1 + $this->maxChildHeight($childId, $childrenMap, $visited),
            $children,
        );

        return max($heights);
    }

    /**
     * @param  list<int>  $children
     * @param  array<int, bool>  $visited
     */
    private function isLeafOrVisited(array $children, int $nodeId, array $visited): bool
    {
        return $children === [] || isset($visited[$nodeId]);
    }

    private function configuredMaxDepth(): int
    {
        $configured = config('content.lists.max_depth', 5);

        return max(1, is_numeric($configured) ? (int) $configured : 5);
    }
}
