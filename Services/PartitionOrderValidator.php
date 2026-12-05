<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Exceptions\InvalidHierarchyException;

final class PartitionOrderValidator
{
    /**
     * @param  list<int>  $existingIds
     * @param  list<int>  $orderedIds
     */
    public function assertExactPartition(
        array $existingIds,
        array $orderedIds,
        string $childType,
        string $parentType,
    ): void {
        if ($this->hasDuplicatesOrCountMismatch($existingIds, $orderedIds)) {
            throw InvalidHierarchyException::mismatchedParent($childType, $parentType);
        }

        $existingLookup = array_flip($existingIds);

        foreach ($orderedIds as $id) {
            $this->assertIdInLookup($id, $existingLookup, $childType, $parentType);
        }
    }

    /**
     * @param  list<int>  $allOwnedIds
     * @param  list<int>  $currentTargetIds
     * @param  list<int>  $orderedIds
     */
    public function assertCrossPartitionTarget(
        array $allOwnedIds,
        array $currentTargetIds,
        array $orderedIds,
        string $childType,
        string $parentType,
    ): void {
        if ($this->hasDuplicates($orderedIds)) {
            throw InvalidHierarchyException::mismatchedParent($childType, $parentType);
        }

        $ownedLookup = array_flip($allOwnedIds);

        foreach ($orderedIds as $id) {
            $this->assertIdInLookup($id, $ownedLookup, $childType, $parentType);
        }

        $orderedLookup = array_flip($orderedIds);

        foreach ($currentTargetIds as $id) {
            $this->assertIdInLookup($id, $orderedLookup, $childType, $parentType);
        }
    }

    /**
     * @param  array<int, int>  $rows
     * @param  list<int>  $orderedIds
     */
    public function hasDensePositions(array $rows, array $orderedIds): bool
    {
        if ($orderedIds === []) {
            return $rows === [];
        }

        if (array_keys($rows) !== $orderedIds) {
            return false;
        }

        return array_values($rows) === range(0, count($orderedIds) - 1);
    }

    /**
     * @param  list<int>  $existingIds
     * @return list<int>
     */
    public function spliceInsertedId(array $existingIds, int $newId, ?int $position): array
    {
        $index = $this->clampInsertPosition($position, count($existingIds));
        $sequence = $existingIds;
        array_splice($sequence, $index, 0, [$newId]);

        return $sequence;
    }

    public function clampInsertPosition(?int $position, int $existingCount): int
    {
        if ($position === null) {
            return $existingCount;
        }

        return max(0, min($position, $existingCount));
    }

    /**
     * @param  list<int>  $existingIds
     * @param  list<int>  $orderedIds
     */
    private function hasDuplicatesOrCountMismatch(array $existingIds, array $orderedIds): bool
    {
        return count($existingIds) !== count($orderedIds) || $this->hasDuplicates($orderedIds);
    }

    /**
     * @param  list<int>  $ids
     */
    private function hasDuplicates(array $ids): bool
    {
        return count($ids) !== count(array_unique($ids));
    }

    /**
     * @param  array<int, int|string>  $lookup
     */
    private function assertIdInLookup(int $id, array $lookup, string $childType, string $parentType): void
    {
        if (! array_key_exists($id, $lookup)) {
            throw InvalidHierarchyException::mismatchedParent($childType, $parentType);
        }
    }
}
