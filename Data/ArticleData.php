<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class ArticleData extends OutputData
{
    /**
     * @param  list<BlockData>  $blocks
     */
    public function __construct(
        public int $id,
        public ?string $key,
        public int $position,
        public string $layout,
        public ?string $variant,
        public ?string $eyebrow,
        public ?string $heading,
        public ?string $subheading,
        public ?string $icon,
        public bool $isVisible,
        public array $blocks = [],
    ) {}

    /**
     * @return list<BlockData>
     */
    public function visibleBlocks(): array
    {
        return array_values(array_filter(
            $this->blocks,
            static fn (BlockData $block): bool => $block->isVisible,
        ));
    }

    /**
     * @return list<BlockData>
     */
    public function blocksInSlot(string $slot = 'default'): array
    {
        return array_values(array_filter(
            $this->blocks,
            static fn (BlockData $block): bool => $block->slot === $slot,
        ));
    }

    /**
     * @return list<string>
     */
    public function slots(): array
    {
        return array_values(array_unique(array_map(
            static fn (BlockData $block): string => $block->slot,
            $this->blocks,
        )));
    }

    public function block(string $key): ?BlockData
    {
        $matches = array_values(array_filter(
            $this->blocks,
            static fn (BlockData $block): bool => $block->key === $key,
        ));

        return $matches[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: DtoValues::int($data, 'id'),
            key: DtoValues::nullableString($data, 'key'),
            position: DtoValues::int($data, 'position'),
            layout: DtoValues::string($data, 'layout', 'default'),
            variant: DtoValues::nullableString($data, 'variant'),
            eyebrow: DtoValues::nullableString($data, 'eyebrow'),
            heading: DtoValues::nullableString($data, 'heading'),
            subheading: DtoValues::nullableString($data, 'subheading'),
            icon: DtoValues::nullableString($data, 'icon'),
            isVisible: DtoValues::bool($data, 'is_visible', true),
            blocks: DtoValues::mapList($data, 'blocks', BlockData::fromArray(...)),
        );
    }
}
