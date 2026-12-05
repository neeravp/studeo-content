<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

interface EmbedResolver
{
    /**
     * Validate allowlisted embed provider, reference, and scalar parameters before persistence.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, bool|float|int|string|null>
     */
    public function validate(string $provider, ?string $reference = null, array $params = []): array;

    /**
     * Resolve structured safe embed payload for host rendering outside cached document views.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function resolve(string $provider, ?string $reference = null, array $params = []): array;
}
