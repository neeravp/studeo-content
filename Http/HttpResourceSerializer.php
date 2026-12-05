<?php

declare(strict_types=1);

namespace Studeo\Content\Http;

use Illuminate\Database\Eloquent\Model;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\BlockData;
use Studeo\Content\Data\EmbedBlockData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\BlockDataHydrator;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\DocumentEmbedResolver;
use Studeo\Content\Services\DocumentViewAssembler;

final class HttpResourceSerializer
{
    public function __construct(
        private readonly DocumentViewAssembler $assembler,
        private readonly DocumentEmbedResolver $documentEmbeds,
        private readonly BlockTypeRegistry $registry,
        private readonly BlockDataHydrator $blockHydrator,
        private readonly ContentMediaResolver $mediaResolver,
        private readonly EmbedResolver $dynamicEmbeds,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function document(Document $document): array
    {
        $view = $this->assembler->assemble($document, includeHidden: $document->isDraft());

        return $this->documentEmbeds->resolve($view)->toArray();
    }

    /**
     * @return array<string, mixed>
     */
    public function section(Section $section): array
    {
        return [
            'id' => $section->id,
            'document_id' => $section->document_id,
            'key' => $section->key,
            'position' => $section->position,
            'eyebrow' => $section->eyebrow,
            'heading' => $section->heading,
            'subheading' => $section->subheading,
            'icon' => $section->icon,
            'variant' => $section->variant,
            'is_visible' => $section->is_visible,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function article(Article $article): array
    {
        $blocks = $article->blocks()->orderBy('slot')->orderBy('position')->orderBy('id')->get();
        $hydratedModels = $this->registry->hydrateBatch($blocks->all());
        $resolvedMedia = $this->resolveMedia($hydratedModels);

        $serializedBlocks = array_map(
            fn (Block $block): array => $this->hydrateAndResolveBlock($block, $hydratedModels[$block->id] ?? null, $resolvedMedia)->toArray(),
            $blocks->all(),
        );

        return [...$this->articleFields($article), 'blocks' => array_values($serializedBlocks)];
    }

    /**
     * @return array<string, mixed>
     */
    public function block(Block $block): array
    {
        $hydratedModels = $this->registry->hydrateBatch([$block]);
        $resolvedMedia = $this->resolveMedia($hydratedModels);
        $dto = $this->hydrateAndResolveBlock($block, $hydratedModels[$block->id] ?? null, $resolvedMedia);

        return [...$dto->toArray(), 'article_id' => $block->article_id];
    }

    /**
     * @return array<string, mixed>
     */
    public function listItem(ListItem $item): array
    {
        return [
            'id' => $item->id,
            'list_block_id' => $item->list_block_id,
            'parent_id' => $item->parent_id,
            'position' => $item->position,
            'label' => $item->label,
            'body' => $item->body,
            'url' => $item->url,
            'icon' => $item->icon,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function articleFields(Article $article): array
    {
        return [
            'id' => $article->id,
            'section_id' => $article->section_id,
            'key' => $article->key,
            'position' => $article->position,
            'layout' => $article->layout,
            'variant' => $article->variant,
            'eyebrow' => $article->eyebrow,
            'heading' => $article->heading,
            'subheading' => $article->subheading,
            'icon' => $article->icon,
            'is_visible' => $article->is_visible,
        ];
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
     * @param  array<string, ResolvedMediaData>  $resolvedMedia
     */
    private function hydrateAndResolveBlock(Block $block, ?Model $typedModel, array $resolvedMedia): BlockData
    {
        $dto = $this->blockHydrator->hydrate($block, $typedModel, $resolvedMedia);
        $embed = $dto->embed();

        if (! $this->shouldResolveEmbed($embed)) {
            return $dto;
        }

        /** @var EmbedBlockData $embed */
        $resolved = $this->dynamicEmbeds->resolve($embed->provider, $embed->reference, $embed->params);

        return $dto->withPayload($embed->withResolved($resolved));
    }

    private function shouldResolveEmbed(?EmbedBlockData $embed): bool
    {
        return $embed instanceof EmbedBlockData && config('content.embeds.enabled', false) === true;
    }
}
