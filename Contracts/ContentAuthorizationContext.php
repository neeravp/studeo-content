<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

use Studeo\Content\Enums\ContentAbility;

final readonly class ContentAuthorizationContext
{
    public function __construct(
        public string $actorId,
        public ContentAbility $ability,
        public mixed $subject = null,
    ) {}
}
