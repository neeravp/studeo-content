<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Exceptions\InvalidEmbedException;

final class NullEmbedResolver implements EmbedResolver
{
    public function __construct(
        private readonly EmbedPayloadGuard $guard = new EmbedPayloadGuard,
    ) {}

    public function validate(string $provider, ?string $reference = null, array $params = []): array
    {
        $this->guard->assertSafe($provider, $reference, $params);

        throw InvalidEmbedException::disallowedProvider($provider);
    }

    public function resolve(string $provider, ?string $reference = null, array $params = []): array
    {
        return $this->validate($provider, $reference, $params);
    }
}
