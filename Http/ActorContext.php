<?php

declare(strict_types=1);

namespace Studeo\Content\Http;

use Illuminate\Auth\Access\AuthorizationException;

final class ActorContext
{
    private ?string $actorId = null;

    public function set(?string $actorId): void
    {
        $this->actorId = $actorId;
    }

    public function id(): ?string
    {
        return $this->actorId;
    }

    public function requireId(): string
    {
        if ($this->isMissing()) {
            throw new AuthorizationException('An authenticated actor identifier is required.');
        }

        /** @var non-empty-string $actorId */
        $actorId = $this->actorId;

        return $actorId;
    }

    public function clear(): void
    {
        $this->actorId = null;
    }

    public function isAuthenticated(): bool
    {
        return $this->actorId !== null && $this->actorId !== '';
    }

    /**
     * @phpstan-assert-if-true null|'' $this->actorId
     */
    private function isMissing(): bool
    {
        return $this->actorId === null || $this->actorId === '';
    }
}
