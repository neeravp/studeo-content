<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

final class ContentNotFoundException extends ContentException
{
    public static function document(): self
    {
        return new self('Content document not found.');
    }

    public static function section(): self
    {
        return new self('Content section not found.');
    }

    public static function article(): self
    {
        return new self('Content article not found.');
    }

    public static function block(): self
    {
        return new self('Content block not found.');
    }

    public static function listItem(): self
    {
        return new self('Content list item not found.');
    }

    public static function blueprint(string $key): self
    {
        return new self("Content blueprint [{$key}] is not registered.");
    }
}
