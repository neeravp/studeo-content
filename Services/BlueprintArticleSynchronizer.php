<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Collection;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\BlockBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;

final class BlueprintArticleSynchronizer
{
    public function __construct(
        private readonly BlueprintBlockMaterializer $materializer,
    ) {}

    /**
     * @param  Collection<int, Article>  $articles
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    public function syncSectionContents(int $sectionId, Collection $articles, SectionBlueprint $sectionBlueprint, array &$counts): void
    {
        $this->syncFixedArticles($sectionId, $articles, $sectionBlueprint, $counts);
        $this->ensureMinimumRepeatableArticles($sectionId, $articles->count(), $sectionBlueprint, $counts);
    }

    /**
     * @param  Collection<int, Article>  $articles
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function syncFixedArticles(int $sectionId, Collection $articles, SectionBlueprint $sectionBlueprint, array &$counts): void
    {
        $byKey = $articles->filter(static fn (Article $a): bool => $a->key !== null)->keyBy('key');
        $nextPos = $articles->isEmpty() ? 0 : ((int) $articles->max('position')) + 1;

        foreach ($sectionBlueprint->articles() as $articleBlueprint) {
            /** @var Article|null $existing */
            $existing = $byKey->get($articleBlueprint->key());
            $this->syncOrCreateArticle($sectionId, $existing, $articleBlueprint, $nextPos, $counts);
        }
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function syncOrCreateArticle(
        int $sectionId,
        ?Article $existing,
        ArticleBlueprint $articleBlueprint,
        int &$nextPos,
        array &$counts,
    ): void {
        if ($existing !== null) {
            $this->syncMissingBlocks($existing, $articleBlueprint, $counts);

            return;
        }

        $article = $this->createArticle($sectionId, $articleBlueprint, $nextPos++, $counts);
        $counts['blocks'] += $this->materializer->materializeArticleBlocks($article->id, $articleBlueprint);
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function createArticle(int $sectionId, ArticleBlueprint $articleBlueprint, int $position, array &$counts): Article
    {
        $counts['articles']++;

        return Article::query()->create([
            'section_id' => $sectionId,
            'key' => $articleBlueprint->key(),
            'position' => $position,
            'layout' => $articleBlueprint->getLayout(),
            'variant' => $articleBlueprint->getVariant(),
            'eyebrow' => $articleBlueprint->getEyebrow(),
            'heading' => $articleBlueprint->getHeading(),
            'subheading' => $articleBlueprint->getSubheading(),
            'icon' => $articleBlueprint->getIcon(),
            'is_visible' => $articleBlueprint->isVisible(),
        ]);
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function syncMissingBlocks(Article $article, ArticleBlueprint $articleBlueprint, array &$counts): void
    {
        $byKey = $article->blocks->filter(static fn (Block $b): bool => $b->key !== null)->keyBy('key');
        $slotPositions = $this->resolveNextSlotPositions($article->blocks);

        foreach ($articleBlueprint->blocks() as $blockBlueprint) {
            $this->appendBlockIfMissing($article->id, $blockBlueprint, $byKey, $slotPositions, $counts);
        }
    }

    /**
     * @param  Collection<string|int, Block>  $byKey
     * @param  array<string, int>  $slotPositions
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function appendBlockIfMissing(
        int $articleId,
        BlockBlueprint $blockBlueprint,
        Collection $byKey,
        array &$slotPositions,
        array &$counts,
    ): void {
        if ($byKey->has($blockBlueprint->key)) {
            return;
        }

        $position = $slotPositions[$blockBlueprint->slot] ?? 0;
        $slotPositions[$blockBlueprint->slot] = $position + 1;
        $this->materializer->materializeBlock($articleId, $blockBlueprint, $position);
        $counts['blocks']++;
    }

    /**
     * @param  Collection<int, Block>  $blocks
     * @return array<string, int>
     */
    private function resolveNextSlotPositions(Collection $blocks): array
    {
        $positions = [];

        foreach ($blocks as $block) {
            $positions[$block->slot] = max($positions[$block->slot] ?? 0, $block->position + 1);
        }

        return $positions;
    }

    /**
     * @param  array{sections: int, articles: int, blocks: int}  $counts
     */
    private function ensureMinimumRepeatableArticles(int $sectionId, int $existingCount, SectionBlueprint $sectionBlueprint, array &$counts): void
    {
        $template = $sectionBlueprint->repeatableTemplate();

        if ($template === null) {
            return;
        }

        $missing = $sectionBlueprint->minArticles() - $existingCount;
        $nextPos = $existingCount;

        for ($i = 0; $i < $missing; $i++) {
            $article = $this->createArticle($sectionId, $template, $nextPos++, $counts);
            $counts['blocks'] += $this->materializer->materializeArticleBlocks($article->id, $template);
        }
    }
}
