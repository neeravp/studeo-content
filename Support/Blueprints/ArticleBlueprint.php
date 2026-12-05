<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

use Studeo\Content\Exceptions\InvalidBlueprintException;

final class ArticleBlueprint
{
    private ?string $key;

    private string $layout = 'default';

    private ?string $variant = null;

    private ?string $eyebrow = null;

    private ?string $heading = null;

    private ?string $subheading = null;

    private ?string $icon = null;

    private bool $isVisible = true;

    /** @var list<string>|null */
    private ?array $editableFields = null;

    private string $activeSlot = 'default';

    /** @var array<string, BlockBlueprint> */
    private array $blocks = [];

    public function __construct(?string $key = null)
    {
        if ($key !== null) {
            BlueprintSchema::assertSegmentKey($key);
        }

        $this->key = $key;
    }

    public function layout(string $layout): self
    {
        BlueprintSchema::assertLayoutName($layout);
        $this->layout = $layout;

        return $this;
    }

    public function variant(?string $variant): self
    {
        $this->variant = $variant;

        return $this;
    }

    public function eyebrow(?string $eyebrow): self
    {
        $this->eyebrow = $eyebrow;

        return $this;
    }

    public function heading(?string $heading): self
    {
        $this->heading = $heading;

        return $this;
    }

    public function subheading(?string $subheading): self
    {
        $this->subheading = $subheading;

        return $this;
    }

    public function icon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function visible(bool $isVisible = true): self
    {
        $this->isVisible = $isVisible;

        return $this;
    }

    /**
     * @param  list<string>|null  $fields
     */
    public function editableFields(?array $fields): self
    {
        $this->editableFields = BlueprintFieldSchema::normalizeArticleFields($fields);

        return $this;
    }

    /**
     * @param  callable(self): void  $configure
     */
    public function slot(string $slot, callable $configure): self
    {
        BlueprintSchema::assertSlotName($slot);
        $previousSlot = $this->activeSlot;
        $this->activeSlot = $slot;

        try {
            $configure($this);
        } finally {
            $this->activeSlot = $previousSlot;
        }

        return $this;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  list<string>|null  $editableFields
     */
    public function text(string $key, array $defaults = [], ?string $slot = null, bool $isVisible = true, ?array $editableFields = null): self
    {
        return $this->block('text', $key, $defaults, $slot, $isVisible, $editableFields);
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  list<string>|null  $editableFields
     */
    public function list(string $key, array $defaults = [], ?string $slot = null, bool $isVisible = true, ?array $editableFields = null): self
    {
        return $this->block('list', $key, $defaults, $slot, $isVisible, $editableFields);
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  list<string>|null  $editableFields
     */
    public function image(string $key, array $defaults = [], ?string $slot = null, bool $isVisible = true, ?array $editableFields = null): self
    {
        return $this->block('image', $key, $defaults, $slot, $isVisible, $editableFields);
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  list<string>|null  $editableFields
     */
    public function cta(string $key, array $defaults = [], ?string $slot = null, bool $isVisible = true, ?array $editableFields = null): self
    {
        return $this->block('cta', $key, $defaults, $slot, $isVisible, $editableFields);
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  list<string>|null  $editableFields
     */
    public function embed(string $key, array $defaults = [], ?string $slot = null, bool $isVisible = true, ?array $editableFields = null): self
    {
        return $this->block('embed', $key, $defaults, $slot, $isVisible, $editableFields);
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @param  list<string>|null  $editableFields
     */
    public function block(string $type, string $key, array $defaults = [], ?string $slot = null, bool $isVisible = true, ?array $editableFields = null): self
    {
        if (isset($this->blocks[$key])) {
            throw InvalidBlueprintException::duplicateKey('block', $key);
        }

        $targetSlot = $slot ?? $this->activeSlot;
        $this->blocks[$key] = new BlockBlueprint($type, $key, $targetSlot, $defaults, $isVisible, $editableFields);

        return $this;
    }

    public function key(): ?string
    {
        return $this->key;
    }

    public function getLayout(): string
    {
        return $this->layout;
    }

    public function getVariant(): ?string
    {
        return $this->variant;
    }

    public function getEyebrow(): ?string
    {
        return $this->eyebrow;
    }

    public function getHeading(): ?string
    {
        return $this->heading;
    }

    public function getSubheading(): ?string
    {
        return $this->subheading;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function isVisible(): bool
    {
        return $this->isVisible;
    }

    /**
     * @return list<string>|null
     */
    public function getEditableFields(): ?array
    {
        return $this->editableFields;
    }

    /**
     * @return list<BlockBlueprint>
     */
    public function blocks(): array
    {
        return array_values($this->blocks);
    }

    public function findBlock(string $key): ?BlockBlueprint
    {
        return $this->blocks[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'layout' => $this->layout,
            'variant' => $this->variant,
            'eyebrow' => $this->eyebrow,
            'heading' => $this->heading,
            'subheading' => $this->subheading,
            'icon' => $this->icon,
            'is_visible' => $this->isVisible,
            'editable_fields' => $this->editableFields,
            'blocks' => array_map(static fn (BlockBlueprint $block): array => $block->toArray(), $this->blocks()),
        ];
    }
}
