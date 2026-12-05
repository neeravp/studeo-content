<?php

declare(strict_types=1);

namespace Studeo\Content\Services\BlockTypes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;
use InvalidArgumentException;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Models\CtaBlock;
use Studeo\Content\Rules\SafeUrlRule;

final class CtaBlockDefinition implements BlockTypeDefinition
{
    public function type(): string
    {
        return 'cta';
    }

    public function modelClass(): string
    {
        return CtaBlock::class;
    }

    public function defaultPayload(): array
    {
        return [
            'label' => '',
            'url' => '/',
            'target' => null,
            'variant' => null,
            'icon' => null,
        ];
    }

    public function validatePayload(array $payload): array
    {
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($payload, [
            'label' => ['required', 'string', 'max:255'],
            'url' => ['required', 'string', new SafeUrlRule],
            'target' => ['nullable', 'string', new Enum(CtaTarget::class)],
            'variant' => ['nullable', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:100'],
        ])->validate();

        return array_merge($this->defaultPayload(), $validated);
    }

    public function persist(int $blockId, array $payload): Model
    {
        $merged = array_merge($this->defaultPayload(), $payload);

        return CtaBlock::query()->updateOrCreate(
            ['block_id' => $blockId],
            [
                'label' => $merged['label'],
                'url' => $merged['url'],
                'target' => $merged['target'],
                'variant' => $merged['variant'],
                'icon' => $merged['icon'],
            ],
        );
    }

    public function hydrateBatch(array $blockIds): array
    {
        if ($blockIds === []) {
            return [];
        }

        /** @var array<int, CtaBlock> $models */
        $models = CtaBlock::query()
            ->whereIn('block_id', $blockIds)
            ->get()
            ->keyBy('block_id')
            ->all();

        return $models;
    }

    public function serialize(Model $typedBlock): array
    {
        $ctaBlock = $this->requireCtaBlock($typedBlock);

        return [
            'label' => $ctaBlock->label,
            'url' => $ctaBlock->url,
            'target' => $ctaBlock->target?->value,
            'variant' => $ctaBlock->variant,
            'icon' => $ctaBlock->icon,
        ];
    }

    public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
    {
        return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
    }

    private function requireCtaBlock(Model $typedBlock): CtaBlock
    {
        if (! $typedBlock instanceof CtaBlock) {
            throw new InvalidArgumentException('Expected instance of '.CtaBlock::class.'.');
        }

        return $typedBlock;
    }
}
