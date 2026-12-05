<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Collection;
use Studeo\Content\Models\Block;

final class BlockOrderingService
{
    public function __construct(
        private readonly PartitionOrderValidator $validator = new PartitionOrderValidator,
    ) {}

    /**
     * @return list<int>
     */
    public function lockBlockIdsInSlot(int $articleId, string $slot): array
    {
        return array_keys($this->lockBlockPositionsInSlot($articleId, $slot));
    }

    /**
     * @param  list<int>  $existingIds
     */
    public function placeBlock(int $articleId, string $slot, int $blockId, array $existingIds, ?int $position): void
    {
        if ($this->appendsAtEnd($position, count($existingIds))) {
            return;
        }

        $sequence = $this->validator->spliceInsertedId($existingIds, $blockId, $position);
        $this->applyBlockPositions($articleId, $slot, $sequence);
    }

    public function compactBlocks(int $articleId, string $slot): void
    {
        $rows = $this->lockBlockPositionsInSlot($articleId, $slot);
        $orderedIds = array_keys($rows);

        if (! $this->validator->hasDensePositions($rows, $orderedIds)) {
            $this->applyBlockPositions($articleId, $slot, $orderedIds);
        }
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorderBlocks(int $articleId, string $targetSlot, array $orderedIds): bool
    {
        $blocks = $this->lockArticleBlocks($articleId);
        $targetRows = $this->extractTargetSlotRows($blocks, $targetSlot);
        $this->validator->assertCrossPartitionTarget($this->extractIds($blocks), array_keys($targetRows), $orderedIds, 'block', 'article slot');
        $sourceSlots = $this->collectMovedSourceSlots($blocks, $orderedIds, $targetSlot);

        if ($this->isNoOpReorder($sourceSlots, $targetRows, $orderedIds)) {
            return false;
        }

        return $this->applyCrossSlotReorder($articleId, $targetSlot, $orderedIds, $sourceSlots);
    }

    /**
     * @param  list<int>  $orderedIds
     * @param  list<string>  $sourceSlots
     */
    private function applyCrossSlotReorder(int $articleId, string $targetSlot, array $orderedIds, array $sourceSlots): bool
    {
        $this->applyBlockPositions($articleId, $targetSlot, $orderedIds);

        foreach ($sourceSlots as $slot) {
            $this->compactBlocks($articleId, $slot);
        }

        return true;
    }

    /**
     * @return array<int, int>
     */
    private function lockBlockPositionsInSlot(int $articleId, string $slot): array
    {
        /** @var array<int, int> $rows */
        $rows = Block::query()
            ->where('article_id', $articleId)
            ->inSlot($slot)
            ->ordered()
            ->lockForUpdate()
            ->pluck('position', 'id')
            ->all();

        return $rows;
    }

    /**
     * @return Collection<int, Block>
     */
    private function lockArticleBlocks(int $articleId): Collection
    {
        return Block::query()
            ->where('article_id', $articleId)
            ->ordered()
            ->lockForUpdate()
            ->get(['id', 'slot', 'position'])
            ->keyBy('id');
    }

    /**
     * @param  Collection<int, Block>  $blocks
     * @return list<int>
     */
    private function extractIds(Collection $blocks): array
    {
        /** @var list<int> $ids */
        $ids = array_values($blocks->keys()->map(static fn (int|string $id): int => (int) $id)->all());

        return $ids;
    }

    /**
     * @param  Collection<int, Block>  $blocks
     * @return array<int, int>
     */
    private function extractTargetSlotRows(Collection $blocks, string $targetSlot): array
    {
        $rows = [];

        foreach ($blocks as $block) {
            $this->appendTargetRow($rows, $block, $targetSlot);
        }

        return $rows;
    }

    /**
     * @param  array<int, int>  $rows
     */
    private function appendTargetRow(array &$rows, Block $block, string $targetSlot): void
    {
        if ($block->slot === $targetSlot) {
            $rows[$block->id] = $block->position;
        }
    }

    /**
     * @param  Collection<int, Block>  $blocks
     * @param  list<int>  $orderedIds
     * @return list<string>
     */
    private function collectMovedSourceSlots(Collection $blocks, array $orderedIds, string $targetSlot): array
    {
        $sources = [];

        foreach ($orderedIds as $blockId) {
            $this->appendSourceSlot($sources, $blocks->get($blockId), $targetSlot);
        }

        return array_values(array_unique($sources));
    }

    /**
     * @param  list<string>  $sources
     */
    private function appendSourceSlot(array &$sources, ?Block $block, string $targetSlot): void
    {
        if ($this->hasDifferentSlot($block, $targetSlot)) {
            /** @var Block $block */
            $sources[] = $block->slot;
        }
    }

    private function appendsAtEnd(?int $position, int $existingCount): bool
    {
        return $position === null || $position >= $existingCount;
    }

    private function hasDifferentSlot(?Block $block, string $targetSlot): bool
    {
        return $block !== null && $block->slot !== $targetSlot;
    }

    /**
     * @param  list<string>  $sourceSlots
     * @param  array<int, int>  $targetRows
     * @param  list<int>  $orderedIds
     */
    private function isNoOpReorder(array $sourceSlots, array $targetRows, array $orderedIds): bool
    {
        return $sourceSlots === [] && $this->validator->hasDensePositions($targetRows, $orderedIds);
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function applyBlockPositions(int $articleId, string $slot, array $orderedIds): void
    {
        foreach ($orderedIds as $position => $blockId) {
            Block::query()->where('article_id', $articleId)->whereKey($blockId)->update([
                'slot' => $slot,
                'position' => $position,
            ]);
        }
    }
}
