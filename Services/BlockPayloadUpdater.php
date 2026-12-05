<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Model;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\ImageBlock;

final class BlockPayloadUpdater
{
    public function __construct(
        private readonly MediaReferenceCleanupService $mediaCleanup,
        private readonly BlueprintFieldGuard $fieldGuard,
    ) {}

    /**
     * @param  array<string, mixed>  $incomingPayload
     */
    public function apply(Block $block, BlockTypeDefinition $definition, array $incomingPayload): bool
    {
        $existing = $definition->hydrateBatch([$block->id])[$block->id] ?? null;
        $before = $this->resolveExistingPayload($definition, $existing);
        $validated = $definition->validatePayload(array_merge($before, $incomingPayload));

        if ($this->isUnchangedPayload($before, $validated)) {
            return false;
        }

        $cleanupSnapshot = $this->persistValidatedPayload($block, $definition, $existing, $before, $validated);
        $this->mediaCleanup->scheduleCleanup($cleanupSnapshot);

        return true;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $validated
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    private function persistValidatedPayload(
        Block $block,
        BlockTypeDefinition $definition,
        ?Model $existing,
        array $before,
        array $validated,
    ): array {
        $this->fieldGuard->assertBlockPayloadFieldsAllowed($block, $before, $validated);
        $cleanupSnapshot = $this->snapshotReplacedImage($block->type, $existing, $validated);
        $definition->persist($block->id, $validated);

        return $cleanupSnapshot;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveExistingPayload(BlockTypeDefinition $definition, ?Model $existing): array
    {
        return $existing === null ? $definition->defaultPayload() : $definition->serialize($existing);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $validated
     */
    private function isUnchangedPayload(array $before, array $validated): bool
    {
        $comparableBefore = $this->normalizeForComparison(array_intersect_key($before, $validated));
        $comparableAfter = $this->normalizeForComparison($validated);

        return $comparableBefore === $comparableAfter;
    }

    /**
     * Sort associative keys recursively so MySQL JSON key ordering does not break no-op equality.
     *
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function normalizeForComparison(array $data): array
    {
        foreach ($data as $key => $value) {
            $data[$key] = $this->normalizeComparisonEntry($value);
        }

        if (! array_is_list($data)) {
            ksort($data);
        }

        return $data;
    }

    private function normalizeComparisonEntry(mixed $value): mixed
    {
        return is_array($value) ? $this->normalizeForComparison($value) : $value;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    private function snapshotReplacedImage(string $type, ?Model $existing, array $validated): array
    {
        if (! $this->isReplacingImageReference($type, $existing, $validated)) {
            return [];
        }

        /** @var ImageBlock $existing */
        return $this->mediaCleanup->snapshotReference($existing->media_ref, $existing->media_preset);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function isReplacingImageReference(string $type, ?Model $existing, array $validated): bool
    {
        return $type === 'image'
            && $existing instanceof ImageBlock
            && $existing->media_ref !== null
            && $existing->media_ref !== ($validated['media_ref'] ?? null);
    }
}
