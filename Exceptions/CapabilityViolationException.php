<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

final class CapabilityViolationException extends ContentException
{
    public static function disallowed(string $operation): self
    {
        return new self("Content capability policy does not allow operation [{$operation}].");
    }

    public static function disallowedBlockType(string $type): self
    {
        return new self("Content capability policy does not allow block type [{$type}].");
    }

    public static function disallowedLayout(string $layout): self
    {
        return new self("Content capability policy does not allow article layout [{$layout}].");
    }

    public static function disallowedVariant(string $variant): self
    {
        return new self("Content capability policy does not allow variant [{$variant}].");
    }

    public static function disallowedField(string $field): self
    {
        return new self("Blueprint field policy does not allow modifying field [{$field}].");
    }

    public static function articleBoundsExceeded(int $min, ?int $max): self
    {
        if ($max === null) {
            return new self("Repeatable article count must be at least {$min}.");
        }

        return new self("Repeatable article count must remain between {$min} and {$max}.");
    }
}
