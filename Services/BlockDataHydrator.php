<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Studeo\Content\Contracts\ContentTextRenderer;
use Studeo\Content\Data\BlockData;
use Studeo\Content\Data\CtaBlockData;
use Studeo\Content\Data\EmbedBlockData;
use Studeo\Content\Data\ImageBlockData;
use Studeo\Content\Data\ListBlockData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\TextBlockData;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\CtaBlock;
use Studeo\Content\Models\EmbedBlock;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Support\OutputData;

final class BlockDataHydrator
{
    public function __construct(
        private readonly BlockTypeRegistry $registry,
        private readonly ContentTextRenderer $textRenderer,
        private readonly ListItemTreeBuilder $listTreeBuilder,
    ) {}

    /**
     * @param  iterable<Model>  $hydratedModels
     * @return list<array{media_ref: string, preset?: string|null}>
     */
    public function collectMediaReferences(iterable $hydratedModels): array
    {
        $references = [];
        $seen = [];

        foreach ($hydratedModels as $model) {
            $this->appendImageReference($model, $references, $seen);
        }

        return $references;
    }

    /**
     * @param  array<string, ResolvedMediaData>  $resolvedMedia
     */
    public function hydrate(Block $block, ?Model $typedModel, array $resolvedMedia): BlockData
    {
        return new BlockData(
            id: $block->id,
            type: $block->type,
            slot: $block->slot,
            key: $block->key,
            position: $block->position,
            isVisible: $block->is_visible,
            payload: $this->hydratePayload($block->type, $typedModel, $resolvedMedia),
        );
    }

    /**
     * @param  list<array{media_ref: string, preset?: string|null}>  $references
     * @param  array<string, bool>  $seen
     */
    private function appendImageReference(Model $model, array &$references, array &$seen): void
    {
        if (! $model instanceof ImageBlock) {
            return;
        }

        $mediaRef = trim((string) $model->media_ref);

        if ($this->shouldSkipMediaRef($mediaRef, $seen)) {
            return;
        }

        $seen[$mediaRef] = true;
        $references[] = [
            'media_ref' => $mediaRef,
            'preset' => $model->media_preset,
        ];
    }

    /**
     * @param  array<string, bool>  $seen
     */
    private function shouldSkipMediaRef(string $mediaRef, array $seen): bool
    {
        return $mediaRef === '' || isset($seen[$mediaRef]);
    }

    /**
     * @param  array<string, ResolvedMediaData>  $resolvedMedia
     * @return OutputData|array<string, mixed>|null
     */
    private function hydratePayload(string $type, ?Model $typedModel, array $resolvedMedia): OutputData|array|null
    {
        if ($typedModel === null) {
            return null;
        }

        return match ($type) {
            'text' => $this->hydrateText($typedModel),
            'list' => $this->hydrateList($typedModel),
            'image' => $this->hydrateImage($typedModel, $resolvedMedia),
            'cta' => $this->hydrateCta($typedModel),
            'embed' => $this->hydrateEmbed($typedModel),
            default => $this->registry->get($type)->serialize($typedModel),
        };
    }

    private function hydrateText(Model $typedModel): TextBlockData
    {
        if (! $typedModel instanceof TextBlock) {
            throw new InvalidArgumentException('Expected instance of '.TextBlock::class.'.');
        }

        return new TextBlockData(
            title: $typedModel->title,
            content: $typedModel->content,
            format: $typedModel->format,
            renderedHtml: $this->textRenderer->render($typedModel->content, $typedModel->format),
        );
    }

    private function hydrateList(Model $typedModel): ListBlockData
    {
        if (! $typedModel instanceof ListBlock) {
            throw new InvalidArgumentException('Expected instance of '.ListBlock::class.'.');
        }

        /** @var Collection<int, ListItem> $items */
        $items = $typedModel->relationLoaded('items')
            ? $typedModel->items
            : $typedModel->items()->ordered()->get();

        return new ListBlockData(
            title: $typedModel->title,
            intro: $typedModel->intro,
            outro: $typedModel->outro,
            variant: $typedModel->variant,
            items: $this->listTreeBuilder->build($items),
        );
    }

    /**
     * @param  array<string, ResolvedMediaData>  $resolvedMedia
     */
    private function hydrateImage(Model $typedModel, array $resolvedMedia): ImageBlockData
    {
        if (! $typedModel instanceof ImageBlock) {
            throw new InvalidArgumentException('Expected instance of '.ImageBlock::class.'.');
        }

        $mediaRef = $typedModel->media_ref;
        $resolved = $mediaRef !== null ? ($resolvedMedia[trim($mediaRef)] ?? null) : null;

        return new ImageBlockData(
            mediaRef: $mediaRef,
            mediaPreset: $typedModel->media_preset,
            title: $typedModel->title,
            altText: $typedModel->alt_text,
            caption: $typedModel->caption,
            linkUrl: $typedModel->link_url,
            focalX: $typedModel->focal_x,
            focalY: $typedModel->focal_y,
            frame: $typedModel->frame,
            lightbox: $typedModel->lightbox,
            media: $resolved,
        );
    }

    private function hydrateCta(Model $typedModel): CtaBlockData
    {
        if (! $typedModel instanceof CtaBlock) {
            throw new InvalidArgumentException('Expected instance of '.CtaBlock::class.'.');
        }

        return new CtaBlockData(
            label: $typedModel->label,
            url: $typedModel->url,
            target: $typedModel->target,
            variant: $typedModel->variant,
            icon: $typedModel->icon,
        );
    }

    private function hydrateEmbed(Model $typedModel): EmbedBlockData
    {
        if (! $typedModel instanceof EmbedBlock) {
            throw new InvalidArgumentException('Expected instance of '.EmbedBlock::class.'.');
        }

        return new EmbedBlockData(
            provider: $typedModel->provider,
            reference: $typedModel->reference,
            params: $typedModel->params ?? [],
            resolved: [],
        );
    }
}
