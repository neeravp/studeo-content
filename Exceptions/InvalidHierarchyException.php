<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

final class InvalidHierarchyException extends ContentException
{
    public static function selfReference(int $itemId): self
    {
        return new self("List item #{$itemId} cannot reference itself as a parent.");
    }

    public static function crossListParent(int $itemId, int $parentId): self
    {
        return new self("List item #{$itemId} cannot reference parent #{$parentId} from a different list block.");
    }

    public static function cycleDetected(int $itemId, int $parentId): self
    {
        return new self("Assigning parent #{$parentId} to list item #{$itemId} would introduce a hierarchy cycle.");
    }

    public static function maxDepthExceeded(int $maxDepth): self
    {
        return new self("List item nesting exceeds the maximum allowed depth of {$maxDepth}.");
    }

    public static function mismatchedParent(string $childType, string $parentType): self
    {
        return new self("Content {$childType} does not belong to the specified {$parentType}.");
    }
}
