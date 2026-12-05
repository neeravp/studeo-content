<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Data\ListItemData;
use Studeo\Content\Models\ListItem;

final class ListItemTreeBuilder
{
    /**
     * @param  iterable<ListItem>  $items
     * @return list<ListItemData>
     */
    public function build(iterable $items): array
    {
        $grouped = $this->groupByParent($items);

        return $this->buildBranch($grouped, 0);
    }

    /**
     * @param  iterable<ListItem>  $items
     * @return array<int, list<ListItem>>
     */
    private function groupByParent(iterable $items): array
    {
        $grouped = [];

        foreach ($items as $item) {
            $grouped[$item->parent_id ?? 0][] = $item;
        }

        return $grouped;
    }

    /**
     * @param  array<int, list<ListItem>>  $grouped
     * @return list<ListItemData>
     */
    private function buildBranch(array $grouped, int $parentKey): array
    {
        $children = $grouped[$parentKey] ?? [];

        return array_map(
            fn (ListItem $item): ListItemData => $this->toListItemData($item, $grouped),
            $children,
        );
    }

    /**
     * @param  array<int, list<ListItem>>  $grouped
     */
    private function toListItemData(ListItem $item, array $grouped): ListItemData
    {
        return new ListItemData(
            id: $item->id,
            parentId: $item->parent_id,
            position: $item->position,
            label: $item->label,
            body: $item->body,
            url: $item->url,
            icon: $item->icon,
            children: $this->buildBranch($grouped, $item->id),
        );
    }
}
