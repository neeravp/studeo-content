<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

use Studeo\Content\Enums\TextFormat;

interface ContentTextRenderer
{
    /**
     * Render text block content for the given format into safe HTML output.
     */
    public function render(string $content, TextFormat $format): string;
}
