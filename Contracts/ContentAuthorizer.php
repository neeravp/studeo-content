<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

interface ContentAuthorizer
{
    public function allows(ContentAuthorizationContext $context): bool;
}
