<?php

declare(strict_types=1);

namespace Studeo\Content;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Studeo\Content\Data\ArticleData;
use Studeo\Content\Data\BlockData;
use Studeo\Content\Data\ContentCapabilitiesData;
use Studeo\Content\Data\DocumentData;
use Studeo\Content\Data\SectionData;

/**
 * @implements Arrayable<string, mixed>
 */
final readonly class DocumentView implements Arrayable, JsonSerializable
{
    /**
     * @var array<string, SectionData>
     */
    private array $sectionsByKey;

    /**
     * @var array<string, ArticleData>
     */
    private array $articlesByPath;

    /**
     * @var array<string, BlockData>
     */
    private array $blocksByPath;

    /**
     * @var array<string, array<string, list<BlockData>>>
     */
    private array $slotsByArticlePath;

    public function __construct(
        private DocumentData $document,
    ) {
        $indexed = self::indexSections($document->sections);
        $this->sectionsByKey = $indexed['sections'];
        $this->articlesByPath = $indexed['articles'];
        $this->blocksByPath = $indexed['blocks'];
        $this->slotsByArticlePath = $indexed['slots'];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(DocumentData::fromArray($data));
    }

    public function document(): DocumentData
    {
        return $this->document;
    }

    public function capabilities(): ContentCapabilitiesData
    {
        return $this->document->capabilities;
    }

    /**
     * @return list<SectionData>
     */
    public function sections(): array
    {
        return $this->document->sections;
    }

    /**
     * @return list<SectionData>
     */
    public function visibleSections(): array
    {
        return array_values(array_filter(
            $this->document->sections,
            static fn (SectionData $section): bool => $section->isVisible,
        ));
    }

    public function section(string $key): ?SectionData
    {
        return $this->sectionsByKey[$key] ?? null;
    }

    public function article(string $path): ?ArticleData
    {
        return $this->articlesByPath[$path] ?? null;
    }

    public function block(string $path): ?BlockData
    {
        return $this->blocksByPath[$path] ?? null;
    }

    /**
     * @return list<BlockData>
     */
    public function blocksInSlot(string $articlePath, string $slot = 'default'): array
    {
        return $this->slotsByArticlePath[$articlePath][$slot] ?? [];
    }

    public function has(string $path): bool
    {
        return isset($this->sectionsByKey[$path])
            || isset($this->articlesByPath[$path])
            || isset($this->blocksByPath[$path]);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return $this->document->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param  list<SectionData>  $sections
     * @return array{
     *     sections: array<string, SectionData>,
     *     articles: array<string, ArticleData>,
     *     blocks: array<string, BlockData>,
     *     slots: array<string, array<string, list<BlockData>>>
     * }
     */
    private static function indexSections(array $sections): array
    {
        $indexes = [
            'sections' => [],
            'articles' => [],
            'blocks' => [],
            'slots' => [],
        ];

        foreach ($sections as $section) {
            self::indexSection($section, $indexes);
        }

        return $indexes;
    }

    /**
     * @param  array{
     *     sections: array<string, SectionData>,
     *     articles: array<string, ArticleData>,
     *     blocks: array<string, BlockData>,
     *     slots: array<string, array<string, list<BlockData>>>
     * }  $indexes
     */
    private static function indexSection(SectionData $section, array &$indexes): void
    {
        if (! self::hasKey($section->key)) {
            return;
        }

        /** @var non-empty-string $sectionKey */
        $sectionKey = $section->key;
        $indexes['sections'][$sectionKey] = $section;

        foreach ($section->articles as $article) {
            self::indexArticle($sectionKey, $article, $indexes);
        }
    }

    /**
     * @param  array{
     *     sections: array<string, SectionData>,
     *     articles: array<string, ArticleData>,
     *     blocks: array<string, BlockData>,
     *     slots: array<string, array<string, list<BlockData>>>
     * }  $indexes
     */
    private static function indexArticle(string $sectionKey, ArticleData $article, array &$indexes): void
    {
        if (! self::hasKey($article->key)) {
            return;
        }

        /** @var non-empty-string $articleKey */
        $articleKey = $article->key;
        $articlePath = "{$sectionKey}.{$articleKey}";
        $indexes['articles'][$articlePath] = $article;

        foreach ($article->blocks as $block) {
            self::indexBlock($articlePath, $block, $indexes);
        }
    }

    /**
     * @param  array{
     *     sections: array<string, SectionData>,
     *     articles: array<string, ArticleData>,
     *     blocks: array<string, BlockData>,
     *     slots: array<string, array<string, list<BlockData>>>
     * }  $indexes
     */
    private static function indexBlock(string $articlePath, BlockData $block, array &$indexes): void
    {
        $indexes['slots'][$articlePath][$block->slot][] = $block;

        if (! self::hasKey($block->key)) {
            return;
        }

        /** @var non-empty-string $blockKey */
        $blockKey = $block->key;
        $indexes['blocks']["{$articlePath}.{$blockKey}"] = $block;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $key
     */
    private static function hasKey(?string $key): bool
    {
        return $key !== null && $key !== '';
    }
}
