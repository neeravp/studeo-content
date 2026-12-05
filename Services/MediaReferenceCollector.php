<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Support\Tables;

final class MediaReferenceCollector
{
    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function forDocument(int $documentId): array
    {
        $sectionsTable = Tables::name('sections');
        $articlesTable = Tables::name('articles');

        $rows = $this->joinedArticleImages()
            ->join($sectionsTable, "{$sectionsTable}.id", '=', "{$articlesTable}.section_id")
            ->where("{$sectionsTable}.document_id", $documentId)
            ->get($this->imageColumns());

        return $this->collectUniqueFromModels($rows);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function forSection(int $sectionId): array
    {
        $articlesTable = Tables::name('articles');

        $rows = $this->joinedArticleImages()
            ->where("{$articlesTable}.section_id", $sectionId)
            ->get($this->imageColumns());

        return $this->collectUniqueFromModels($rows);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function forArticle(int $articleId): array
    {
        $blocksTable = Tables::name('blocks');

        $rows = $this->joinedBlockImages()
            ->where("{$blocksTable}.article_id", $articleId)
            ->get($this->imageColumns());

        return $this->collectUniqueFromModels($rows);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function forBlock(int $blockId): array
    {
        $rows = ImageBlock::query()
            ->where('block_id', $blockId)
            ->whereNotNull('media_ref')
            ->get(['media_ref', 'media_preset']);

        return $this->collectUniqueFromModels($rows);
    }

    /**
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function forReference(?string $mediaRef, ?string $preset = null): array
    {
        $unique = [];
        $this->appendUniqueReference($unique, $mediaRef, $preset);

        return array_values($unique);
    }

    /**
     * @param  list<array{media_ref: string, media_preset: string|null}>  $references
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    public function normalizeReferences(array $references): array
    {
        $unique = [];

        foreach ($references as $entry) {
            $this->appendUniqueReference($unique, $entry['media_ref'], $entry['media_preset']);
        }

        return array_values($unique);
    }

    /**
     * @return Builder<ImageBlock>
     */
    private function joinedBlockImages(): Builder
    {
        $imageTable = Tables::name('image_blocks');
        $blocksTable = Tables::name('blocks');

        return ImageBlock::query()
            ->join($blocksTable, "{$blocksTable}.id", '=', "{$imageTable}.block_id")
            ->whereNotNull("{$imageTable}.media_ref");
    }

    /**
     * @return Builder<ImageBlock>
     */
    private function joinedArticleImages(): Builder
    {
        $blocksTable = Tables::name('blocks');
        $articlesTable = Tables::name('articles');

        return $this->joinedBlockImages()
            ->join($articlesTable, "{$articlesTable}.id", '=', "{$blocksTable}.article_id");
    }

    /**
     * @return list<string>
     */
    private function imageColumns(): array
    {
        $imageTable = Tables::name('image_blocks');

        return ["{$imageTable}.media_ref", "{$imageTable}.media_preset"];
    }

    /**
     * @param  Collection<int, ImageBlock>  $rows
     * @return list<array{media_ref: string, media_preset: string|null}>
     */
    private function collectUniqueFromModels(Collection $rows): array
    {
        $unique = [];

        foreach ($rows as $row) {
            $this->appendUniqueReference($unique, $row->media_ref, $row->media_preset);
        }

        return array_values($unique);
    }

    /**
     * @param  array<string, array{media_ref: string, media_preset: string|null}>  $unique
     */
    private function appendUniqueReference(array &$unique, ?string $mediaRef, ?string $mediaPreset): void
    {
        if ($mediaRef === null) {
            return;
        }

        $trimmed = trim($mediaRef);

        if ($this->shouldSkipReference($trimmed, $unique)) {
            return;
        }

        $unique[$trimmed] = [
            'media_ref' => $trimmed,
            'media_preset' => $this->normalizePreset($mediaPreset),
        ];
    }

    /**
     * @param  array<string, array{media_ref: string, media_preset: string|null}>  $unique
     */
    private function shouldSkipReference(string $mediaRef, array $unique): bool
    {
        return $mediaRef === '' || isset($unique[$mediaRef]);
    }

    private function normalizePreset(?string $preset): ?string
    {
        if ($preset === null) {
            return null;
        }

        $trimmed = trim($preset);

        return $trimmed === '' ? null : $trimmed;
    }
}
