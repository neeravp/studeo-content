<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class ContentCapabilitiesData extends OutputData
{
    /**
     * @param  list<string>|null  $allowedBlockTypes
     * @param  list<string>|null  $allowedLayouts
     * @param  list<string>|null  $allowedVariants
     */
    public function __construct(
        public bool $canEditContent = true,
        public bool $canAddSections = true,
        public bool $canReorderSections = true,
        public bool $canDeleteSections = true,
        public bool $canChangeSectionVariant = true,
        public bool $canAddArticles = true,
        public bool $canReorderArticles = true,
        public bool $canDeleteArticles = true,
        public bool $canChangeArticleLayout = true,
        public bool $canAddBlocks = true,
        public bool $canReorderBlocks = true,
        public bool $canDeleteBlocks = true,
        public ?array $allowedBlockTypes = null,
        public ?array $allowedLayouts = null,
        public ?array $allowedVariants = null,
        public ?int $minArticles = null,
        public ?int $maxArticles = null,
        public bool $canToggleVisibility = true,
    ) {}

    public static function fromCapabilities(ContentCapabilities $capabilities): self
    {
        return new self(
            canEditContent: $capabilities->canEditContent,
            canAddSections: $capabilities->canAddSections,
            canReorderSections: $capabilities->canReorderSections,
            canDeleteSections: $capabilities->canDeleteSections,
            canChangeSectionVariant: $capabilities->canChangeSectionVariant,
            canAddArticles: $capabilities->canAddArticles,
            canReorderArticles: $capabilities->canReorderArticles,
            canDeleteArticles: $capabilities->canDeleteArticles,
            canChangeArticleLayout: $capabilities->canChangeArticleLayout,
            canAddBlocks: $capabilities->canAddBlocks,
            canReorderBlocks: $capabilities->canReorderBlocks,
            canDeleteBlocks: $capabilities->canDeleteBlocks,
            allowedBlockTypes: $capabilities->allowedBlockTypes,
            allowedLayouts: $capabilities->allowedLayouts,
            allowedVariants: $capabilities->allowedVariants,
            minArticles: $capabilities->minArticles,
            maxArticles: $capabilities->maxArticles,
            canToggleVisibility: $capabilities->canToggleVisibility,
        );
    }

    public function toCapabilities(): ContentCapabilities
    {
        return new ContentCapabilities(
            canEditContent: $this->canEditContent,
            canAddSections: $this->canAddSections,
            canReorderSections: $this->canReorderSections,
            canDeleteSections: $this->canDeleteSections,
            canChangeSectionVariant: $this->canChangeSectionVariant,
            canAddArticles: $this->canAddArticles,
            canReorderArticles: $this->canReorderArticles,
            canDeleteArticles: $this->canDeleteArticles,
            canChangeArticleLayout: $this->canChangeArticleLayout,
            canAddBlocks: $this->canAddBlocks,
            canReorderBlocks: $this->canReorderBlocks,
            canDeleteBlocks: $this->canDeleteBlocks,
            allowedBlockTypes: $this->allowedBlockTypes,
            allowedLayouts: $this->allowedLayouts,
            allowedVariants: $this->allowedVariants,
            minArticles: $this->minArticles,
            maxArticles: $this->maxArticles,
            canToggleVisibility: $this->canToggleVisibility,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            canEditContent: DtoValues::bool($data, 'can_edit_content', true),
            canAddSections: DtoValues::bool($data, 'can_add_sections', true),
            canReorderSections: DtoValues::bool($data, 'can_reorder_sections', true),
            canDeleteSections: DtoValues::bool($data, 'can_delete_sections', true),
            canChangeSectionVariant: DtoValues::bool($data, 'can_change_section_variant', true),
            canAddArticles: DtoValues::bool($data, 'can_add_articles', true),
            canReorderArticles: DtoValues::bool($data, 'can_reorder_articles', true),
            canDeleteArticles: DtoValues::bool($data, 'can_delete_articles', true),
            canChangeArticleLayout: DtoValues::bool($data, 'can_change_article_layout', true),
            canAddBlocks: DtoValues::bool($data, 'can_add_blocks', true),
            canReorderBlocks: DtoValues::bool($data, 'can_reorder_blocks', true),
            canDeleteBlocks: DtoValues::bool($data, 'can_delete_blocks', true),
            allowedBlockTypes: DtoValues::nullableStringList($data, 'allowed_block_types'),
            allowedLayouts: DtoValues::nullableStringList($data, 'allowed_layouts'),
            allowedVariants: DtoValues::nullableStringList($data, 'allowed_variants'),
            minArticles: DtoValues::nullableInt($data, 'min_articles'),
            maxArticles: DtoValues::nullableInt($data, 'max_articles'),
            canToggleVisibility: DtoValues::bool($data, 'can_toggle_visibility', true),
        );
    }
}
