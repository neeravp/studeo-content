<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

use Studeo\Content\DocumentBlueprint;

interface BlueprintLoader
{
    public function load(string $path): DocumentBlueprint;
}
