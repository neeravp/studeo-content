<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Data\ArticleData;
use Studeo\Content\Data\BlockData;
use Studeo\Content\Data\ContentCapabilitiesData;
use Studeo\Content\Data\DocumentData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\SectionData;
use Studeo\Content\DocumentView;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\Section;
use Studeo\Content\Support\ContentCapabilities;

final class DocumentViewAssembler
{
    public function __construct(
        private readonly BlockTypeRegistry $registry,
        private readonly ContentMediaResolver $mediaResolver,
        private readonly BlockDataHydrator $blockHydrator,
        private readonly BlueprintRegistry $blueprints = new BlueprintRegistry,
    ) {}

    public function assemble(
        Document $document,
        bool $includeHidden = false,
        ?ContentCapabilities $capabilities = null,
    ): DocumentView {
        $sections = $this->loadSections($document->id, $includeHidden);
        $hydratedModels = $this->registry->hydrateBatch($this->collectBlocks($sections));
        $resolvedMedia = $this->resolveMedia($hydratedModels);

        $sectionDtos = array_map(
            fn (Section $section): SectionData => $this->toSectionData($section, $hydratedModels, $resolvedMedia),
            $sections->all(),
        );

        $documentData = new DocumentData(
            id: $document->id,
            documentableType: $document->documentable_type,
            documentableId: $document->documentable_id,
            state: $document->state,
            blueprintKey: $document->blueprint_key,
            version: $document->version,
            publishedAt: $document->published_at?->toIso8601String(),
            capabilities: ContentCapabilitiesData::fromCapabilities($capabilities ?? $this->blueprints->capabilitiesFor($document->blueprint_key)),
            sections: array_values($sectionDtos),
        );

        return new DocumentView($documentData);
    }

    /**
     * @return Collection<int, Section>
     */
    private function loadSections(int $documentId, bool $includeHidden): Collection
    {
        $query = Section::query()->where('document_id', $documentId);

        if (! $includeHidden) {
            $query->where('is_visible', true);
        }

        return $query
            ->ordered()
            ->with([
                'articles' => fn (Relation $relation): mixed => $this->constrainArticles($relation, $includeHidden),
                'articles.blocks' => fn (Relation $relation): mixed => $this->constrainBlocks($relation, $includeHidden),
            ])
            ->get();
    }

    /**
     * @param  Relation<Article, Section, Collection<int, Article>>  $relation
     * @return Relation<Article, Section, Collection<int, Article>>
     */
    private function constrainArticles(Relation $relation, bool $includeHidden): Relation
    {
        if (! $includeHidden) {
            $relation->where('is_visible', true);
        }

        return $relation->orderBy('position')->orderBy('id');
    }

    /**
     * @param  Relation<Block, Article, Collection<int, Block>>  $relation
     * @return Relation<Block, Article, Collection<int, Block>>
     */
    private function constrainBlocks(Relation $relation, bool $includeHidden): Relation
    {
        if (! $includeHidden) {
            $relation->where('is_visible', true);
        }

        return $relation->orderBy('slot')->orderBy('position')->orderBy('id');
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
     * @param  array<int, Model>  $hydratedModels
     * @return array<string, ResolvedMediaData>
     */
    private function resolveMedia(array $hydratedModels): array
    {
        $references = $this->blockHydrator->collectMediaReferences($hydratedModels);

        if ($references === []) {
            return [];
        }

        return $this->mediaResolver->resolveMany($references);
    }

    /**
     * @param  array<int, Model>  $hydratedModels
     * @param  array<string, ResolvedMediaData>  $resolvedMedia
     */
    private function toSectionData(Section $section, array $hydratedModels, array $resolvedMedia): SectionData
    {
        $articles = array_map(
            fn (Article $article): ArticleData => $this->toArticleData($article, $hydratedModels, $resolvedMedia),
            $section->articles->all(),
        );

        return new SectionData(
            id: $section->id,
            key: $section->key,
            position: $section->position,
            eyebrow: $section->eyebrow,
            heading: $section->heading,
            subheading: $section->subheading,
            icon: $section->icon,
            variant: $section->variant,
            isVisible: $section->is_visible,
            articles: array_values($articles),
        );
    }

    /**
     * @param  array<int, Model>  $hydratedModels
     * @param  array<string, ResolvedMediaData>  $resolvedMedia
     */
    private function toArticleData(Article $article, array $hydratedModels, array $resolvedMedia): ArticleData
    {
        $blocks = array_map(
            fn (Block $block): BlockData => $this->blockHydrator->hydrate(
                $block,
                $hydratedModels[$block->id] ?? null,
                $resolvedMedia,
            ),
            $article->blocks->all(),
        );

        return new ArticleData(
            id: $article->id,
            key: $article->key,
            position: $article->position,
            layout: $article->layout,
            variant: $article->variant,
            eyebrow: $article->eyebrow,
            heading: $article->heading,
            subheading: $article->subheading,
            icon: $article->icon,
            isVisible: $article->is_visible,
            blocks: array_values($blocks),
        );
    }
}
