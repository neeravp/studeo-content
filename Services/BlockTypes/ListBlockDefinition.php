<?php

declare(strict_types=1);

namespace Studeo\Content\Services\BlockTypes;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Rules\ContentTypeKeyRule;

final class ListBlockDefinition implements BlockTypeDefinition
{
    public function type(): string
    {
        return 'list';
    }

    public function modelClass(): string
    {
        return ListBlock::class;
    }

    public function defaultPayload(): array
    {
        return [
            'title' => null,
            'intro' => null,
            'outro' => null,
            'variant' => 'bullet',
        ];
    }

    public function validatePayload(array $payload): array
    {
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($payload, [
            'title' => ['nullable', 'string', 'max:255'],
            'intro' => ['nullable', 'string'],
            'outro' => ['nullable', 'string'],
            'variant' => ['sometimes', 'string', new ContentTypeKeyRule(60)],
        ])->validate();

        return array_merge($this->defaultPayload(), $validated);
    }

    public function persist(int $blockId, array $payload): Model
    {
        $merged = array_merge($this->defaultPayload(), $payload);

        return ListBlock::query()->updateOrCreate(
            ['block_id' => $blockId],
            [
                'title' => $merged['title'],
                'intro' => $merged['intro'],
                'outro' => $merged['outro'],
                'variant' => $merged['variant'],
            ],
        );
    }

    public function hydrateBatch(array $blockIds): array
    {
        if ($blockIds === []) {
            return [];
        }

        /** @var array<int, ListBlock> $models */
        $models = ListBlock::query()
            ->whereIn('block_id', $blockIds)
            ->with([
                'items' => static function (Relation $query): void {
                    $query->orderBy('position')->orderBy('id');
                },
            ])
            ->get()
            ->keyBy('block_id')
            ->all();

        return $models;
    }

    public function serialize(Model $typedBlock): array
    {
        $listBlock = $this->requireListBlock($typedBlock);

        return [
            'title' => $listBlock->title,
            'intro' => $listBlock->intro,
            'outro' => $listBlock->outro,
            'variant' => $listBlock->variant,
            'items' => $this->serializeItems($this->resolveOrderedItems($listBlock)),
        ];
    }

    public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
    {
        $source = $this->requireListBlock($sourceTypedBlock);

        /** @var ListBlock $target */
        $target = $this->persist($targetBlockId, [
            'title' => $source->title,
            'intro' => $source->intro,
            'outro' => $source->outro,
            'variant' => $source->variant,
        ]);

        $this->cloneItemsTopologically($source, $target);

        return $target;
    }

    private function requireListBlock(Model $typedBlock): ListBlock
    {
        if (! $typedBlock instanceof ListBlock) {
            throw new InvalidArgumentException('Expected instance of '.ListBlock::class.'.');
        }

        return $typedBlock;
    }

    /**
     * @return Collection<int, ListItem>
     */
    private function resolveOrderedItems(ListBlock $listBlock): Collection
    {
        if ($listBlock->relationLoaded('items')) {
            return $listBlock->items;
        }

        return $listBlock->items()->ordered()->get();
    }

    /**
     * @param  Collection<int, ListItem>  $items
     * @return list<array<string, int|string|null>>
     */
    private function serializeItems(Collection $items): array
    {
        return array_values($items->map(static fn (ListItem $item): array => [
            'id' => $item->id,
            'parent_id' => $item->parent_id,
            'position' => $item->position,
            'label' => $item->label,
            'body' => $item->body,
            'url' => $item->url,
            'icon' => $item->icon,
        ])->all());
    }

    private function cloneItemsTopologically(ListBlock $source, ListBlock $target): void
    {
        $items = $this->resolveOrderedItems($source);

        if ($items->isEmpty()) {
            return;
        }

        $grouped = $this->groupItemsByParent($items);
        $this->insertBranch($target->id, $grouped, 0, null);
    }

    /**
     * @param  Collection<int, ListItem>  $items
     * @return array<int, list<ListItem>>
     */
    private function groupItemsByParent(Collection $items): array
    {
        $grouped = [];

        foreach ($items as $item) {
            $grouped[$item->parent_id ?? 0][] = $item;
        }

        return $grouped;
    }

    /**
     * @param  array<int, list<ListItem>>  $grouped
     */
    private function insertBranch(int $targetListId, array $grouped, int $sourceParentKey, ?int $targetParentId): void
    {
        $children = $grouped[$sourceParentKey] ?? [];

        foreach ($children as $item) {
            $this->cloneItemNode($targetListId, $grouped, $item, $targetParentId);
        }
    }

    /**
     * @param  array<int, list<ListItem>>  $grouped
     */
    private function cloneItemNode(int $targetListId, array $grouped, ListItem $item, ?int $targetParentId): void
    {
        $created = ListItem::query()->create([
            'list_block_id' => $targetListId,
            'parent_id' => $targetParentId,
            'position' => $item->position,
            'label' => $item->label,
            'body' => $item->body,
            'url' => $item->url,
            'icon' => $item->icon,
        ]);

        $this->insertBranch($targetListId, $grouped, $item->id, $created->id);
    }
}
