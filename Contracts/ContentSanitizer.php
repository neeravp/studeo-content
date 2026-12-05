<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

interface ContentSanitizer
{
    /**
     * Filter an authored HTML fragment against a strict tag, attribute, and URI-scheme allowlist.
     */
    public function sanitize(string $html): string;
}
