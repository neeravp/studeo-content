<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Exceptions\InvalidHierarchyException;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\BlockBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;

final class BlueprintBlockMaterializer
{
    public function __construct(
        private readonly BlockTypeRegistry $registry,
        private readonly ContentInputValidator $validator,
    ) {}

    public function assertBlueprintBlockTypesExist(DocumentBlueprint $blueprint): void
    {
        foreach ($blueprint->sections() as $section) {
            $this->assertSectionBlockTypesExist($section);
        }
    }

    public function assertArticleBlockTypesExist(ArticleBlueprint $article): void
    {
        foreach ($article->blocks() as $block) {
            $this->assertRegisteredBlockType($block->type);
        }
    }

    public function materializeArticleBlocks(int $articleId, ArticleBlueprint $article): int
    {
        $slotPositions = [];
        $created = 0;

        foreach ($article->blocks() as $blockBlueprint) {
            $position = $slotPositions[$blockBlueprint->slot] ?? 0;
            $slotPositions[$blockBlueprint->slot] = $position + 1;
            $this->materializeBlock($articleId, $blockBlueprint, $position);
            $created++;
        }

        return $created;
    }

    public function materializeBlock(int $articleId, BlockBlueprint $blockBlueprint, int $position): Block
    {
        $this->assertRegisteredBlockType($blockBlueprint->type);
        $block = $this->createBlockRecord($articleId, $blockBlueprint, $position);
        $this->persistTypedBlock($block->id, $blockBlueprint);

        return $block;
    }

    private function createBlockRecord(int $articleId, BlockBlueprint $blockBlueprint, int $position): Block
    {
        return Block::query()->create([
            'article_id' => $articleId,
            'type' => $blockBlueprint->type,
            'slot' => $blockBlueprint->slot,
            'key' => $blockBlueprint->key,
            'position' => $position,
            'is_visible' => $blockBlueprint->isVisible,
        ]);
    }

    private function persistTypedBlock(int $blockId, BlockBlueprint $blockBlueprint): void
    {
        $definition = $this->registry->get($blockBlueprint->type);
        [$payload, $starterItems] = $this->extractPayloadAndItems($blockBlueprint);
        $validated = $definition->validatePayload(array_merge($definition->defaultPayload(), $payload));
        $typed = $definition->persist($blockId, $validated);

        if ($this->hasStarterItemsToPersist($typed, $starterItems)) {
            /** @var ListBlock $typed */
            $this->persistStarterListItems($typed->id, $starterItems);
        }
    }

    private function assertSectionBlockTypesExist(SectionBlueprint $section): void
    {
        foreach ($section->articles() as $article) {
            $this->assertArticleBlockTypesExist($article);
        }

        $repeatable = $section->repeatableTemplate();

        if ($repeatable !== null) {
            $this->assertArticleBlockTypesExist($repeatable);
        }
    }

    private function assertRegisteredBlockType(string $type): void
    {
        if (! $this->registry->has($type)) {
            throw InvalidBlueprintException::unknownBlockType($type);
        }
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private function extractPayloadAndItems(BlockBlueprint $blockBlueprint): array
    {
        $payload = $blockBlueprint->defaults;
        $items = [];

        if ($this->hasStarterListItems($blockBlueprint->type, $payload)) {
            /** @var list<array<string, mixed>> $rawItems */
            $rawItems = $payload['items'];
            $items = $rawItems;
            unset($payload['items']);
        }

        return [$payload, $items];
    }

    /**
     * @param  list<array<string, mixed>>  $starterItems
     */
    private function hasStarterItemsToPersist(mixed $typed, array $starterItems): bool
    {
        return $typed instanceof ListBlock && $starterItems !== [];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function hasStarterListItems(string $type, array $payload): bool
    {
        return $type === 'list' && isset($payload['items']) && is_array($payload['items']);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function persistStarterListItems(int $listBlockId, array $items, ?int $parentId = null, int $depth = 1): void
    {
        $maxDepth = $this->configuredMaxListDepth();

        if ($depth > $maxDepth) {
            throw InvalidHierarchyException::maxDepthExceeded($maxDepth);
        }

        foreach (array_values($items) as $position => $itemData) {
            $this->createStarterListItem($listBlockId, $itemData, $parentId, $position, $depth);
        }
    }

    /**
     * @param  array<string, mixed>  $itemData
     */
    private function createStarterListItem(int $listBlockId, array $itemData, ?int $parentId, int $position, int $depth): void
    {
        $children = $this->extractChildren($itemData);
        $fields = [
            'parent_id' => $parentId,
            'position' => $position,
            'label' => $itemData['label'] ?? null,
            'body' => $itemData['body'] ?? null,
            'url' => $itemData['url'] ?? null,
            'icon' => $itemData['icon'] ?? null,
        ];

        $this->validator->validateListItemFields($fields);
        $created = ListItem::query()->create(['list_block_id' => $listBlockId, ...$fields]);

        if ($children !== []) {
            $this->persistStarterListItems($listBlockId, $children, $created->id, $depth + 1);
        }
    }

    /**
     * @param  array<string, mixed>  $itemData
     * @return list<array<string, mixed>>
     */
    private function extractChildren(array $itemData): array
    {
        if (! $this->hasChildrenList($itemData)) {
            return [];
        }

        /** @var list<array<string, mixed>> $children */
        $children = $itemData['children'];

        return $children;
    }

    /**
     * @param  array<string, mixed>  $itemData
     */
    private function hasChildrenList(array $itemData): bool
    {
        return isset($itemData['children']) && is_array($itemData['children']);
    }

    private function configuredMaxListDepth(): int
    {
        $configured = config('content.lists.max_depth', 5);

        return is_numeric($configured) ? max(1, (int) $configured) : 5;
    }
}
