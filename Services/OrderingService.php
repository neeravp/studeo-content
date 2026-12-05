<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Models\Article;
use Studeo\Content\Models\Section;

final class OrderingService
{
    public function __construct(
        private readonly PartitionOrderValidator $validator = new PartitionOrderValidator,
    ) {}

    /**
     * @return list<int>
     */
    public function lockSectionIds(int $documentId): array
    {
        return array_keys($this->lockSectionPositions($documentId));
    }

    /**
     * @return list<int>
     */
    public function lockArticleIds(int $sectionId): array
    {
        return array_keys($this->lockArticlePositions($sectionId));
    }

    /**
     * @param  list<int>  $existingIds
     */
    public function placeSection(int $documentId, int $sectionId, array $existingIds, ?int $position): void
    {
        if ($this->appendsAtEnd($position, count($existingIds))) {
            return;
        }

        $sequence = $this->validator->spliceInsertedId($existingIds, $sectionId, $position);
        $this->applySectionPositions($documentId, $sequence);
    }

    /**
     * @param  list<int>  $existingIds
     */
    public function placeArticle(int $sectionId, int $articleId, array $existingIds, ?int $position): void
    {
        if ($this->appendsAtEnd($position, count($existingIds))) {
            return;
        }

        $sequence = $this->validator->spliceInsertedId($existingIds, $articleId, $position);
        $this->applyArticlePositions($sectionId, $sequence);
    }

    public function compactSections(int $documentId): void
    {
        $rows = $this->lockSectionPositions($documentId);
        $orderedIds = array_keys($rows);

        if (! $this->validator->hasDensePositions($rows, $orderedIds)) {
            $this->applySectionPositions($documentId, $orderedIds);
        }
    }

    public function compactArticles(int $sectionId): void
    {
        $rows = $this->lockArticlePositions($sectionId);
        $orderedIds = array_keys($rows);

        if (! $this->validator->hasDensePositions($rows, $orderedIds)) {
            $this->applyArticlePositions($sectionId, $orderedIds);
        }
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorderSections(int $documentId, array $orderedIds): bool
    {
        $rows = $this->lockSectionPositions($documentId);
        $this->validator->assertExactPartition(array_keys($rows), $orderedIds, 'section', 'document');

        if ($this->validator->hasDensePositions($rows, $orderedIds)) {
            return false;
        }

        $this->applySectionPositions($documentId, $orderedIds);

        return true;
    }

    /**
     * @param  list<int>  $orderedIds
     */
    public function reorderArticles(int $sectionId, array $orderedIds): bool
    {
        $rows = $this->lockArticlePositions($sectionId);
        $this->validator->assertExactPartition(array_keys($rows), $orderedIds, 'article', 'section');

        if ($this->validator->hasDensePositions($rows, $orderedIds)) {
            return false;
        }

        $this->applyArticlePositions($sectionId, $orderedIds);

        return true;
    }

    /**
     * @return array<int, int>
     */
    private function lockSectionPositions(int $documentId): array
    {
        /** @var array<int, int> $rows */
        $rows = Section::query()
            ->where('document_id', $documentId)
            ->ordered()
            ->lockForUpdate()
            ->pluck('position', 'id')
            ->all();

        return $rows;
    }

    /**
     * @return array<int, int>
     */
    private function lockArticlePositions(int $sectionId): array
    {
        /** @var array<int, int> $rows */
        $rows = Article::query()
            ->where('section_id', $sectionId)
            ->ordered()
            ->lockForUpdate()
            ->pluck('position', 'id')
            ->all();

        return $rows;
    }

    private function appendsAtEnd(?int $position, int $existingCount): bool
    {
        return $position === null || $position >= $existingCount;
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function applySectionPositions(int $documentId, array $orderedIds): void
    {
        foreach ($orderedIds as $position => $id) {
            Section::query()->where('document_id', $documentId)->whereKey($id)->update(['position' => $position]);
        }
    }

    /**
     * @param  list<int>  $orderedIds
     */
    private function applyArticlePositions(int $sectionId, array $orderedIds): void
    {
        foreach ($orderedIds as $position => $id) {
            Article::query()->where('section_id', $sectionId)->whereKey($id)->update(['position' => $position]);
        }
    }
}
