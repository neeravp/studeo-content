<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Support\ContentCapabilities;

final class SectionBlueprint
{
    private string $key;

    private ?string $variant = null;

    private ?string $eyebrow = null;

    private ?string $heading = null;

    private ?string $subheading = null;

    private ?string $icon = null;

    private bool $isVisible = true;

    private ?ContentCapabilities $capabilities = null;

    /** @var list<string>|null */
    private ?array $editableFields = null;

    /** @var array<string, ArticleBlueprint> */
    private array $articles = [];

    private ?ArticleBlueprint $repeatableTemplate = null;

    private int $minArticles = 0;

    private ?int $maxArticles = null;

    public function __construct(string $key)
    {
        BlueprintSchema::assertSegmentKey($key);
        $this->key = $key;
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

    public function capabilities(ContentCapabilities $capabilities): self
    {
        $this->capabilities = $capabilities;

        return $this;
    }

    /**
     * @param  list<string>|null  $fields
     */
    public function editableFields(?array $fields): self
    {
        $this->editableFields = BlueprintFieldSchema::normalizeSectionFields($fields);

        return $this;
    }

    /**
     * @param  callable(ArticleBlueprint): void  $configure
     */
    public function article(string $key, callable $configure): self
    {
        if (isset($this->articles[$key])) {
            throw InvalidBlueprintException::duplicateKey('article', $key);
        }

        $article = new ArticleBlueprint($key);
        $configure($article);
        $this->articles[$key] = $article;

        return $this;
    }

    /**
     * @param  callable(ArticleBlueprint): void  $configure
     */
    public function repeatableArticle(callable $configure, int $min = 0, ?int $max = null): self
    {
        if ($this->repeatableTemplate !== null) {
            throw InvalidBlueprintException::invalidShape("Section [{$this->key}] already defines a repeatable article template");
        }

        BlueprintSchema::assertRepeatableBounds($min, $max);
        $template = new ArticleBlueprint;
        $configure($template);

        $this->repeatableTemplate = $template;
        $this->minArticles = $min;
        $this->maxArticles = $max;

        return $this;
    }

    public function key(): string
    {
        return $this->key;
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

    public function getCapabilities(): ?ContentCapabilities
    {
        return $this->capabilities;
    }

    /**
     * @return list<string>|null
     */
    public function getEditableFields(): ?array
    {
        return $this->editableFields;
    }

    public function resolvedCapabilities(ContentCapabilities $documentCapabilities): ContentCapabilities
    {
        if ($this->capabilities !== null) {
            return $this->capabilities;
        }

        if ($this->repeatableTemplate !== null) {
            return ContentCapabilities::repeatableArticles($this->minArticles, $this->maxArticles);
        }

        return $documentCapabilities;
    }

    /**
     * @return list<ArticleBlueprint>
     */
    public function articles(): array
    {
        return array_values($this->articles);
    }

    public function findArticle(string $key): ?ArticleBlueprint
    {
        return $this->articles[$key] ?? null;
    }

    public function repeatableTemplate(): ?ArticleBlueprint
    {
        return $this->repeatableTemplate;
    }

    public function isRepeatable(): bool
    {
        return $this->repeatableTemplate !== null;
    }

    public function minArticles(): int
    {
        return $this->minArticles;
    }

    public function maxArticles(): ?int
    {
        return $this->maxArticles;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'variant' => $this->variant,
            'eyebrow' => $this->eyebrow,
            'heading' => $this->heading,
            'subheading' => $this->subheading,
            'icon' => $this->icon,
            'is_visible' => $this->isVisible,
            'editable_fields' => $this->editableFields,
            'capabilities' => $this->capabilities === null ? null : BlueprintCapabilitiesCodec::toArray($this->capabilities),
            'articles' => array_map(static fn (ArticleBlueprint $article): array => $article->toArray(), $this->articles()),
            'repeatable_article' => $this->repeatableTemplate === null ? null : [
                'min' => $this->minArticles,
                'max' => $this->maxArticles,
                'template' => $this->repeatableTemplate->toArray(),
            ],
        ];
    }
}
