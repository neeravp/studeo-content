<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use SplFileInfo;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\Exceptions\ContentMediaException;

final class NullContentMediaResolver implements ContentMediaResolver
{
    public function resolve(string $mediaRef, ?string $preset = null): ?ResolvedMediaData
    {
        return null;
    }

    public function resolveMany(array $references): array
    {
        return [];
    }

    public function store(string|SplFileInfo $source, ?string $preset = null): StoredMediaData
    {
        throw ContentMediaException::uploadsDisabled();
    }

    public function delete(string $mediaRef, ?string $preset = null): void {}

    public function requirements(?string $preset = null): ?MediaRequirementsData
    {
        return null;
    }
}
