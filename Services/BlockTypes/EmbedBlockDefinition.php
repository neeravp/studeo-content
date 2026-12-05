<?php

declare(strict_types=1);

namespace Studeo\Content\Services\BlockTypes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Models\EmbedBlock;
use Studeo\Content\Services\EmbedPayloadGuard;

final class EmbedBlockDefinition implements BlockTypeDefinition
{
    public function __construct(
        private readonly EmbedResolver $embedResolver,
        private readonly EmbedPayloadGuard $payloadGuard = new EmbedPayloadGuard,
    ) {}

    public function type(): string
    {
        return 'embed';
    }

    public function modelClass(): string
    {
        return EmbedBlock::class;
    }

    public function defaultPayload(): array
    {
        return [
            'provider' => '',
            'reference' => null,
            'params' => [],
        ];
    }

    public function validatePayload(array $payload): array
    {
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($payload, [
            'provider' => ['required', 'string', 'max:100'],
            'reference' => ['nullable', 'string', 'max:500'],
            'params' => ['sometimes', 'array'],
        ])->validate();

        return $this->validateWithEmbedSafety($validated);
    }

    public function persist(int $blockId, array $payload): Model
    {
        $merged = array_merge($this->defaultPayload(), $payload);

        return EmbedBlock::query()->updateOrCreate(
            ['block_id' => $blockId],
            [
                'provider' => $merged['provider'],
                'reference' => $merged['reference'],
                'params' => $merged['params'],
            ],
        );
    }

    public function hydrateBatch(array $blockIds): array
    {
        if ($blockIds === []) {
            return [];
        }

        /** @var array<int, EmbedBlock> $models */
        $models = EmbedBlock::query()
            ->whereIn('block_id', $blockIds)
            ->get()
            ->keyBy('block_id')
            ->all();

        return $models;
    }

    public function serialize(Model $typedBlock): array
    {
        $embedBlock = $this->requireEmbedBlock($typedBlock);

        return [
            'provider' => $embedBlock->provider,
            'reference' => $embedBlock->reference,
            'params' => $embedBlock->params ?? [],
        ];
    }

    public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
    {
        return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function validateWithEmbedSafety(array $validated): array
    {
        $provider = (string) $validated['provider'];
        $rawReference = $validated['reference'] ?? null;
        $reference = is_string($rawReference) ? $rawReference : null;
        $rawParams = is_array($validated['params'] ?? null) ? $validated['params'] : [];

        $safeParams = $this->payloadGuard->assertSafe($provider, $reference, $rawParams);
        $resolvedParams = $this->embedResolver->validate($provider, $reference, $safeParams);
        $finalParams = $this->payloadGuard->assertSafe($provider, $reference, $resolvedParams);

        return [
            'provider' => $provider,
            'reference' => $reference,
            'params' => $finalParams,
        ];
    }

    private function requireEmbedBlock(Model $typedBlock): EmbedBlock
    {
        if (! $typedBlock instanceof EmbedBlock) {
            throw new InvalidArgumentException('Expected instance of '.EmbedBlock::class.'.');
        }

        return $typedBlock;
    }
}
