<?php

declare(strict_types=1);

namespace Studeo\Content\Services\BlockTypes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Rules\FocalCoordinateRule;
use Studeo\Content\Rules\SafeUrlRule;

final class ImageBlockDefinition implements BlockTypeDefinition
{
    public function type(): string
    {
        return 'image';
    }

    public function modelClass(): string
    {
        return ImageBlock::class;
    }

    public function defaultPayload(): array
    {
        return [
            'media_ref' => null,
            'media_preset' => null,
            'title' => null,
            'alt_text' => '',
            'caption' => null,
            'link_url' => null,
            'focal_x' => null,
            'focal_y' => null,
            'frame' => null,
            'lightbox' => false,
        ];
    }

    public function validatePayload(array $payload): array
    {
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($payload, [
            'media_ref' => ['nullable', 'string', 'max:255'],
            'media_preset' => ['nullable', 'string', 'max:100'],
            'title' => ['nullable', 'string', 'max:255'],
            'alt_text' => ['sometimes', 'string', 'max:500'],
            'caption' => ['nullable', 'string'],
            'link_url' => ['nullable', 'string', new SafeUrlRule],
            'focal_x' => ['nullable', new FocalCoordinateRule],
            'focal_y' => ['nullable', new FocalCoordinateRule],
            'frame' => ['nullable', 'string', 'max:100'],
            'lightbox' => ['sometimes', 'boolean'],
        ])->validate();

        return $this->normalizePayload(array_merge($this->defaultPayload(), $validated));
    }

    public function persist(int $blockId, array $payload): Model
    {
        $normalized = $this->normalizePayload(array_merge($this->defaultPayload(), $payload));

        return ImageBlock::query()->updateOrCreate(
            ['block_id' => $blockId],
            $normalized,
        );
    }

    public function hydrateBatch(array $blockIds): array
    {
        if ($blockIds === []) {
            return [];
        }

        /** @var array<int, ImageBlock> $models */
        $models = ImageBlock::query()
            ->whereIn('block_id', $blockIds)
            ->get()
            ->keyBy('block_id')
            ->all();

        return $models;
    }

    public function serialize(Model $typedBlock): array
    {
        $imageBlock = $this->requireImageBlock($typedBlock);

        return [
            'media_ref' => $imageBlock->media_ref,
            'media_preset' => $imageBlock->media_preset,
            'title' => $imageBlock->title,
            'alt_text' => $imageBlock->alt_text,
            'caption' => $imageBlock->caption,
            'link_url' => $imageBlock->link_url,
            'focal_x' => $imageBlock->focal_x,
            'focal_y' => $imageBlock->focal_y,
            'frame' => $imageBlock->frame,
            'lightbox' => $imageBlock->lightbox,
        ];
    }

    public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
    {
        return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
    }

    private function requireImageBlock(Model $typedBlock): ImageBlock
    {
        if (! $typedBlock instanceof ImageBlock) {
            throw new InvalidArgumentException('Expected instance of '.ImageBlock::class.'.');
        }

        return $typedBlock;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function normalizePayload(array $payload): array
    {
        return [
            'media_ref' => $payload['media_ref'],
            'media_preset' => $payload['media_preset'],
            'title' => $payload['title'],
            'alt_text' => is_string($payload['alt_text']) ? $payload['alt_text'] : '',
            'caption' => $payload['caption'],
            'link_url' => $payload['link_url'],
            'focal_x' => is_numeric($payload['focal_x']) ? (float) $payload['focal_x'] : null,
            'focal_y' => is_numeric($payload['focal_y']) ? (float) $payload['focal_y'] : null,
            'frame' => $payload['frame'],
            'lightbox' => (bool) $payload['lightbox'],
        ];
    }
}
