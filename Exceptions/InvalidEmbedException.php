<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

final class InvalidEmbedException extends ContentException
{
    public static function embedsDisabled(): self
    {
        return new self('Content embeds are disabled.');
    }

    public static function disallowedProvider(string $provider): self
    {
        return new self("Embed provider [{$provider}] is not allowlisted.");
    }

    public static function unsafePayload(string $reason): self
    {
        return new self("Unsafe embed payload rejected: {$reason}.");
    }

    public static function invalidParams(string $reason): self
    {
        return new self("Invalid embed parameters: {$reason}.");
    }
}
