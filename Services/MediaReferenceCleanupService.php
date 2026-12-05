<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Models\ImageBlock;

final class MediaReferenceCleanupService
{
    public function __construct(
        private readonly ContentMediaResolver $mediaResolver,
        private readonly MediaReferenceCollector $collector = new MediaReferenceCollector,
    ) {}

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function snapshotForDocument(int $documentId): array
    {
        return $this->collector->forDocument($documentId);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function snapshotForSection(int $sectionId): array
    {
        return $this->collector->forSection($sectionId);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function snapshotForArticle(int $articleId): array
    {
        return $this->collector->forArticle($articleId);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function snapshotForBlock(int $blockId): array
    {
        return $this->collector->forBlock($blockId);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function snapshotReference(?string $mediaRef, ?string $preset = null): array
    {
        return $this->collector->forReference($mediaRef, $preset);
    }

    /**
     * Schedule post-commit media deletion for references no longer held in published or draft documents.
     *
     * @param  list<array{media_ref: string, media_preset: string|null}>  $references
     */
    public function scheduleCleanup(array $references): void
    {
        $normalized = $this->collector->normalizeReferences($references);

        if ($normalized === []) {
            return;
        }

        DB::afterCommit(fn () => $this->deleteUnreferenced($normalized));
    }

    /**
     * @param  list<array{media_ref: string, media_preset: string|null}>  $references
     */
    private function deleteUnreferenced(array $references): void
    {
        $refs = array_column($references, 'media_ref');
        /** @var list<string> $stillReferenced */
        $stillReferenced = ImageBlock::query()
            ->whereIn('media_ref', $refs)
            ->distinct()
            ->pluck('media_ref')
            ->all();

        foreach ($references as $entry) {
            $this->deleteIfUnreferenced($entry, $stillReferenced);
        }
    }

    /**
     * @param  array{media_ref: string, media_preset: string|null}  $entry
     * @param  list<string>  $stillReferenced
     */
    private function deleteIfUnreferenced(array $entry, array $stillReferenced): void
    {
        if (in_array($entry['media_ref'], $stillReferenced, true)) {
            return;
        }

        $this->mediaResolver->delete($entry['media_ref'], $entry['media_preset']);
    }
}
