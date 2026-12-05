<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

final class UnsupportedBlockTypeException extends ContentException
{
    public static function unknown(string $type): self
    {
        return new self("Block type [{$type}] is not registered.");
    }

    public static function alreadyRegistered(string $type): self
    {
        return new self("Block type [{$type}] is already registered.");
    }
}
