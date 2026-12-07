<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\OutputData;

final readonly class MediaRequirementsData extends OutputData
{
    /**
     * @param  list<string>  $accept
     */
    public function __construct(
        public int $maxBytes,
        public array $accept,
    ) {}
}
