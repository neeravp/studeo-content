<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Model;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Exceptions\UnsupportedBlockTypeException;
use Studeo\Content\Models\Block;
use Studeo\Content\Support\Keys;

final class BlockTypeRegistry
{
    /**
     * @var array<string, BlockTypeDefinition>
     */
    private array $definitions = [];

    /**
     * @param  iterable<BlockTypeDefinition>  $definitions
     */
    public function __construct(iterable $definitions = [])
    {
        foreach ($definitions as $definition) {
            $this->register($definition);
        }
    }

    public function register(BlockTypeDefinition $definition): void
    {
        $type = $definition->type();
        Keys::assertValidSegment($type, Keys::MAX_SLOT_LENGTH);

        if (isset($this->definitions[$type])) {
            throw UnsupportedBlockTypeException::alreadyRegistered($type);
        }

        $this->definitions[$type] = $definition;
    }

    public function has(string $type): bool
    {
        return isset($this->definitions[$type]);
    }

    public function get(string $type): BlockTypeDefinition
    {
        if (! isset($this->definitions[$type])) {
            throw UnsupportedBlockTypeException::unknown($type);
        }

        return $this->definitions[$type];
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->definitions);
    }

    /**
     * @return list<BlockTypeDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * @param  iterable<Block>  $blocks
     * @return array<int, Model>
     */
    public function hydrateBatch(iterable $blocks): array
    {
        $groupedIds = $this->groupBlockIdsByType($blocks);
        $hydrated = [];

        foreach ($groupedIds as $type => $blockIds) {
            $this->mergeHydratedGroup($type, $blockIds, $hydrated);
        }

        return $hydrated;
    }

    /**
     * @param  iterable<Block>  $blocks
     * @return array<string, list<int>>
     */
    private function groupBlockIdsByType(iterable $blocks): array
    {
        $grouped = [];

        foreach ($blocks as $block) {
            $grouped[$block->type][] = $block->id;
        }

        return $grouped;
    }

    /**
     * @param  list<int>  $blockIds
     * @param  array<int, Model>  $hydrated
     */
    private function mergeHydratedGroup(string $type, array $blockIds, array &$hydrated): void
    {
        $batch = $this->get($type)->hydrateBatch($blockIds);

        foreach ($batch as $blockId => $model) {
            $hydrated[$blockId] = $model;
        }
    }
}
