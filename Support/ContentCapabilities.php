<?php

declare(strict_types=1);

namespace Studeo\Content\Support;

use InvalidArgumentException;
use Studeo\Content\Exceptions\CapabilityViolationException;

final readonly class ContentCapabilities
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
    ) {
        $this->assertValidBounds();
    }

    /**
     * @param  list<string>|null  $allowedBlockTypes
     * @param  list<string>|null  $allowedLayouts
     * @param  list<string>|null  $allowedVariants
     */
    public static function freeform(
        ?array $allowedBlockTypes = null,
        ?array $allowedLayouts = null,
        ?array $allowedVariants = null,
    ): self {
        return new self(
            allowedBlockTypes: $allowedBlockTypes,
            allowedLayouts: $allowedLayouts,
            allowedVariants: $allowedVariants,
        );
    }

    public static function locked(bool $canEditContent = true, bool $canToggleVisibility = true): self
    {
        return new self(
            canEditContent: $canEditContent,
            canAddSections: false,
            canReorderSections: false,
            canDeleteSections: false,
            canChangeSectionVariant: false,
            canAddArticles: false,
            canReorderArticles: false,
            canDeleteArticles: false,
            canChangeArticleLayout: false,
            canAddBlocks: false,
            canReorderBlocks: false,
            canDeleteBlocks: false,
            canToggleVisibility: $canToggleVisibility,
        );
    }

    /**
     * @param  list<string>|null  $allowedLayouts
     * @param  list<string>|null  $allowedVariants
     */
    public static function repeatableArticles(
        ?int $minArticles = null,
        ?int $maxArticles = null,
        ?array $allowedLayouts = null,
        ?array $allowedVariants = null,
    ): self {
        return new self(
            canEditContent: true,
            canAddSections: false,
            canReorderSections: false,
            canDeleteSections: false,
            canChangeSectionVariant: false,
            canAddArticles: true,
            canReorderArticles: true,
            canDeleteArticles: true,
            canChangeArticleLayout: false,
            canAddBlocks: false,
            canReorderBlocks: false,
            canDeleteBlocks: false,
            allowedLayouts: $allowedLayouts,
            allowedVariants: $allowedVariants,
            minArticles: $minArticles,
            maxArticles: $maxArticles,
        );
    }

    public function assertCanEditContent(): void
    {
        $this->assertAllowed($this->canEditContent, 'edit_content');
    }

    public function assertCanToggleVisibility(): void
    {
        $this->assertAllowed($this->canToggleVisibility, 'toggle_visibility');
    }

    public function assertCanAddSections(): void
    {
        $this->assertAllowed($this->canAddSections, 'add_sections');
    }

    public function assertCanReorderSections(): void
    {
        $this->assertAllowed($this->canReorderSections, 'reorder_sections');
    }

    public function assertCanDeleteSections(): void
    {
        $this->assertAllowed($this->canDeleteSections, 'delete_sections');
    }

    public function assertCanChangeSectionVariant(): void
    {
        $this->assertAllowed($this->canChangeSectionVariant, 'change_section_variant');
    }

    public function assertCanAddArticles(?int $currentCount = null): void
    {
        $this->assertAllowed($this->canAddArticles, 'add_articles');

        if ($this->exceedsMaxArticles($currentCount)) {
            throw CapabilityViolationException::articleBoundsExceeded($this->minArticles ?? 0, $this->maxArticles);
        }
    }

    public function assertCanReorderArticles(): void
    {
        $this->assertAllowed($this->canReorderArticles, 'reorder_articles');
    }

    public function assertCanDeleteArticles(?int $currentCount = null): void
    {
        $this->assertAllowed($this->canDeleteArticles, 'delete_articles');

        if ($this->breachesMinArticles($currentCount)) {
            throw CapabilityViolationException::articleBoundsExceeded($this->minArticles ?? 0, $this->maxArticles);
        }
    }

    public function assertCanChangeArticleLayout(): void
    {
        $this->assertAllowed($this->canChangeArticleLayout, 'change_article_layout');
    }

    public function assertCanAddBlocks(): void
    {
        $this->assertAllowed($this->canAddBlocks, 'add_blocks');
    }

    public function assertCanReorderBlocks(): void
    {
        $this->assertAllowed($this->canReorderBlocks, 'reorder_blocks');
    }

    public function assertCanDeleteBlocks(): void
    {
        $this->assertAllowed($this->canDeleteBlocks, 'delete_blocks');
    }

    public function assertBlockTypeAllowed(string $type): void
    {
        if ($this->isDisallowed($this->allowedBlockTypes, $type)) {
            throw CapabilityViolationException::disallowedBlockType($type);
        }
    }

    public function assertLayoutAllowed(string $layout): void
    {
        if ($this->isDisallowed($this->allowedLayouts, $layout)) {
            throw CapabilityViolationException::disallowedLayout($layout);
        }
    }

    public function assertVariantAllowed(?string $variant): void
    {
        if ($this->hasDisallowedVariant($variant)) {
            /** @var string $variant */
            throw CapabilityViolationException::disallowedVariant($variant);
        }
    }

    private function assertAllowed(bool $allowed, string $operation): void
    {
        if (! $allowed) {
            throw CapabilityViolationException::disallowed($operation);
        }
    }

    private function assertValidBounds(): void
    {
        if ($this->hasInvalidBounds()) {
            throw new InvalidArgumentException('ContentCapabilities article min/max bounds must be non-negative with min <= max.');
        }
    }

    private function hasInvalidBounds(): bool
    {
        return $this->isBelowZero($this->minArticles)
            || $this->isBelowZero($this->maxArticles)
            || $this->isMinAboveMax();
    }

    private function isBelowZero(?int $value): bool
    {
        return $value !== null && $value < 0;
    }

    private function isMinAboveMax(): bool
    {
        return $this->minArticles !== null
            && $this->maxArticles !== null
            && $this->minArticles > $this->maxArticles;
    }

    private function exceedsMaxArticles(?int $currentCount): bool
    {
        return $this->maxArticles !== null
            && $currentCount !== null
            && $currentCount >= $this->maxArticles;
    }

    private function breachesMinArticles(?int $currentCount): bool
    {
        return $this->minArticles !== null
            && $currentCount !== null
            && $currentCount <= $this->minArticles;
    }

    private function hasDisallowedVariant(?string $variant): bool
    {
        return $variant !== null && $this->isDisallowed($this->allowedVariants, $variant);
    }

    /**
     * @param  list<string>|null  $allowlist
     */
    private function isDisallowed(?array $allowlist, string $value): bool
    {
        return $allowlist !== null && ! in_array($value, $allowlist, true);
    }
}
