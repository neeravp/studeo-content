<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Collection;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Section;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;

final class BlueprintOrphanCollector
{
    /**
     * @param  Collection<int, Section>  $sections
     * @return array{sections: list<string>, articles: list<string>, blocks: list<string>}
     */
    public function collect(Collection $sections, DocumentBlueprint $blueprint): array
    {
        $orphans = [
            'sections' => [],
            'articles' => [],
            'blocks' => [],
        ];

        foreach ($sections as $section) {
            $this->collectFromSection($section, $blueprint, $orphans);
        }

        return $orphans;
    }

    /**
     * @param  array{sections: list<string>, articles: list<string>, blocks: list<string>}  $orphans
     */
    private function collectFromSection(Section $section, DocumentBlueprint $blueprint, array &$orphans): void
    {
        if (! $this->hasKey($section->key)) {
            return;
        }

        $sectionKey = $section->key;
        $sectionBlueprint = $blueprint->findSection($sectionKey);

        if ($sectionBlueprint === null) {
            $orphans['sections'][] = $sectionKey;

            return;
        }

        foreach ($section->articles as $article) {
            $this->collectFromArticle($sectionKey, $article, $sectionBlueprint, $orphans);
        }
    }

    /**
     * @param  array{sections: list<string>, articles: list<string>, blocks: list<string>}  $orphans
     */
    private function collectFromArticle(
        string $sectionKey,
        Article $article,
        SectionBlueprint $sectionBlueprint,
        array &$orphans,
    ): void {
        if ($this->shouldSkipArticle($article, $sectionBlueprint)) {
            return;
        }

        /** @var non-empty-string $articleKey */
        $articleKey = $article->key;
        $articleBlueprint = $sectionBlueprint->findArticle($articleKey);

        if ($articleBlueprint === null) {
            $orphans['articles'][] = "{$sectionKey}.{$articleKey}";

            return;
        }

        $this->collectFromBlocks("{$sectionKey}.{$articleKey}", $article->blocks, $articleBlueprint, $orphans);
    }

    /**
     * @param  Collection<int, Block>  $blocks
     * @param  array{sections: list<string>, articles: list<string>, blocks: list<string>}  $orphans
     */
    private function collectFromBlocks(
        string $articlePath,
        Collection $blocks,
        ArticleBlueprint $articleBlueprint,
        array &$orphans,
    ): void {
        foreach ($blocks as $block) {
            $this->appendIfOrphanedBlock($articlePath, $block, $articleBlueprint, $orphans);
        }
    }

    /**
     * @param  array{sections: list<string>, articles: list<string>, blocks: list<string>}  $orphans
     */
    private function appendIfOrphanedBlock(
        string $articlePath,
        Block $block,
        ArticleBlueprint $articleBlueprint,
        array &$orphans,
    ): void {
        if ($this->isOrphanedBlock($block->key, $articleBlueprint)) {
            $orphans['blocks'][] = "{$articlePath}.{$block->key}";
        }
    }

    private function shouldSkipArticle(Article $article, SectionBlueprint $sectionBlueprint): bool
    {
        return ! $this->hasKey($article->key) || $sectionBlueprint->isRepeatable();
    }

    private function isOrphanedBlock(?string $key, ArticleBlueprint $articleBlueprint): bool
    {
        return $this->hasKey($key) && $articleBlueprint->findBlock($key) === null;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $key
     */
    private function hasKey(?string $key): bool
    {
        return $key !== null && $key !== '';
    }
}
