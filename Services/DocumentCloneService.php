<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\Section;

final class DocumentCloneService
{
    public function __construct(
        private readonly BlockTypeRegistry $registry,
    ) {}

    public function cloneTree(Document $source, Document $target): void
    {
        if ($source->id === $target->id) {
            throw new InvalidArgumentException('Source and target documents must be distinct.');
        }

        DB::transaction(function () use ($source, $target): void {
            $this->cloneWithinTransaction($source, $target);
        });
    }

    private function cloneWithinTransaction(Document $source, Document $target): void
    {
        $sections = $this->loadSourceSections($source->id);

        if ($sections->isEmpty()) {
            return;
        }

        $hydratedBlocks = $this->registry->hydrateBatch($this->collectBlocks($sections));

        foreach ($sections as $section) {
            $this->cloneSection($section, $target->id, $hydratedBlocks);
        }
    }

    /**
     * @return Collection<int, Section>
     */
    private function loadSourceSections(int $documentId): Collection
    {
        return Section::query()
            ->where('document_id', $documentId)
            ->ordered()
            ->with([
                'articles' => static function (Relation $query): void {
                    $query->orderBy('position')->orderBy('id');
                },
                'articles.blocks' => static function (Relation $query): void {
                    $query->orderBy('slot')->orderBy('position')->orderBy('id');
                },
            ])
            ->get();
    }

    /**
     * @param  Collection<int, Section>  $sections
     * @return list<Block>
     */
    private function collectBlocks(Collection $sections): array
    {
        $blocks = [];

        foreach ($sections as $section) {
            $this->appendSectionBlocks($section, $blocks);
        }

        return $blocks;
    }

    /**
     * @param  list<Block>  $blocks
     */
    private function appendSectionBlocks(Section $section, array &$blocks): void
    {
        foreach ($section->articles as $article) {
            $this->appendArticleBlocks($article, $blocks);
        }
    }

    /**
     * @param  list<Block>  $blocks
     */
    private function appendArticleBlocks(Article $article, array &$blocks): void
    {
        foreach ($article->blocks as $block) {
            $blocks[] = $block;
        }
    }

    /**
     * @param  array<int, Model>  $hydratedBlocks
     */
    private function cloneSection(Section $source, int $targetDocumentId, array $hydratedBlocks): void
    {
        $cloned = Section::query()->create([
            'document_id' => $targetDocumentId,
            'key' => $source->key,
            'position' => $source->position,
            'eyebrow' => $source->eyebrow,
            'heading' => $source->heading,
            'subheading' => $source->subheading,
            'icon' => $source->icon,
            'variant' => $source->variant,
            'is_visible' => $source->is_visible,
        ]);

        foreach ($source->articles as $article) {
            $this->cloneArticle($article, $cloned->id, $hydratedBlocks);
        }
    }

    /**
     * @param  array<int, Model>  $hydratedBlocks
     */
    private function cloneArticle(Article $source, int $targetSectionId, array $hydratedBlocks): void
    {
        $cloned = Article::query()->create([
            'section_id' => $targetSectionId,
            'key' => $source->key,
            'position' => $source->position,
            'layout' => $source->layout,
            'variant' => $source->variant,
            'eyebrow' => $source->eyebrow,
            'heading' => $source->heading,
            'subheading' => $source->subheading,
            'icon' => $source->icon,
            'is_visible' => $source->is_visible,
        ]);

        foreach ($source->blocks as $block) {
            $this->cloneBlock($block, $cloned->id, $hydratedBlocks);
        }
    }

    /**
     * @param  array<int, Model>  $hydratedBlocks
     */
    private function cloneBlock(Block $source, int $targetArticleId, array $hydratedBlocks): void
    {
        $cloned = Block::query()->create([
            'article_id' => $targetArticleId,
            'type' => $source->type,
            'slot' => $source->slot,
            'key' => $source->key,
            'position' => $source->position,
            'is_visible' => $source->is_visible,
        ]);

        $sourceTyped = $hydratedBlocks[$source->id] ?? null;

        if ($sourceTyped === null) {
            return;
        }

        $this->registry->get($source->type)->cloneToBlock($sourceTyped, $cloned->id);
    }
}
