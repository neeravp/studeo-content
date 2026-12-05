<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\ArticleData;
use Studeo\Content\Data\BlockData;
use Studeo\Content\Data\DocumentData;
use Studeo\Content\Data\EmbedBlockData;
use Studeo\Content\Data\SectionData;
use Studeo\Content\DocumentView;

final class DocumentEmbedResolver
{
    public function __construct(
        private readonly EmbedResolver $embedResolver,
    ) {}

    public function resolve(DocumentView $view): DocumentView
    {
        if (! $this->embedsEnabled()) {
            return $view;
        }

        if (! $this->containsEmbedBlock($view->sections())) {
            return $view;
        }

        $document = $view->document();

        return new DocumentView(new DocumentData(
            id: $document->id,
            documentableType: $document->documentableType,
            documentableId: $document->documentableId,
            state: $document->state,
            blueprintKey: $document->blueprintKey,
            version: $document->version,
            publishedAt: $document->publishedAt,
            capabilities: $document->capabilities,
            sections: array_map($this->resolveSection(...), $document->sections),
        ));
    }

    private function embedsEnabled(): bool
    {
        return config('content.embeds.enabled', false) === true;
    }

    /**
     * @param  list<SectionData>  $sections
     */
    private function containsEmbedBlock(array $sections): bool
    {
        return array_filter($sections, $this->sectionHasEmbed(...)) !== [];
    }

    private function sectionHasEmbed(SectionData $section): bool
    {
        return array_filter($section->articles, $this->articleHasEmbed(...)) !== [];
    }

    private function articleHasEmbed(ArticleData $article): bool
    {
        return array_filter($article->blocks, static fn (BlockData $block): bool => $block->embed() !== null) !== [];
    }

    private function resolveSection(SectionData $section): SectionData
    {
        return new SectionData(
            id: $section->id,
            key: $section->key,
            position: $section->position,
            eyebrow: $section->eyebrow,
            heading: $section->heading,
            subheading: $section->subheading,
            icon: $section->icon,
            variant: $section->variant,
            isVisible: $section->isVisible,
            articles: array_map($this->resolveArticle(...), $section->articles),
        );
    }

    private function resolveArticle(ArticleData $article): ArticleData
    {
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
            isVisible: $article->isVisible,
            blocks: array_map($this->resolveBlock(...), $article->blocks),
        );
    }

    private function resolveBlock(BlockData $block): BlockData
    {
        $embed = $block->embed();

        if (! $embed instanceof EmbedBlockData) {
            return $block;
        }

        $resolved = $this->embedResolver->resolve($embed->provider, $embed->reference, $embed->params);

        return $block->withPayload($embed->withResolved($resolved));
    }
}
