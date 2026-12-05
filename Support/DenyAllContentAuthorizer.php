<?php

declare(strict_types=1);

namespace Studeo\Content\Support;

use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;

final class DenyAllContentAuthorizer implements ContentAuthorizer
{
    public function allows(ContentAuthorizationContext $context): bool
    {
        return false;
    }
}
