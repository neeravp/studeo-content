<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

use SplFileInfo;
use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\StoredMediaData;

interface ContentMediaResolver
{
    public function resolve(string $mediaRef, ?string $preset = null): ?ResolvedMediaData;

    /**
     * Resolve multiple media references in one pass for DocumentView projections.
     *
     * @param  list<array{media_ref: string, preset?: string|null}>  $references
     * @return array<string, ResolvedMediaData>
     */
    public function resolveMany(array $references): array;

    public function store(string|SplFileInfo $source, ?string $preset = null): StoredMediaData;

    public function delete(string $mediaRef, ?string $preset = null): void;

    public function requirements(?string $preset = null): ?MediaRequirementsData;
}
