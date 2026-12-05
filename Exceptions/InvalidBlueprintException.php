<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

final class InvalidBlueprintException extends ContentException
{
    public static function invalidKey(string $key): self
    {
        return new self("Invalid blueprint key [{$key}].");
    }

    public static function duplicateKey(string $scope, string $key): self
    {
        return new self("Duplicate blueprint {$scope} key [{$key}].");
    }

    public static function unknownBlockType(string $type): self
    {
        return new self("Blueprint references unknown block type [{$type}].");
    }

    public static function invalidRepeatableBounds(int $min, int $max): self
    {
        return new self("Repeatable article minimum ({$min}) cannot exceed maximum ({$max}).");
    }

    public static function invalidShape(string $reason): self
    {
        return new self("Invalid blueprint definition: {$reason}.");
    }

    public static function unreadableSource(string $path, string $reason): self
    {
        return new self("Unable to load blueprint [{$path}]: {$reason}.");
    }
}
