<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use InvalidArgumentException;
use RuntimeException;
use SplFileInfo;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\Exceptions\ContentMediaException;
use Studeo\Images\Data\StoredImage;
use Studeo\Images\Exceptions\ImageRejected;
use Studeo\Images\Images;

final class StudeoImagesMediaResolver implements ContentMediaResolver
{
    public function __construct(
        private readonly Images $images,
        private readonly StudeoImagesPresetRequirements $presetRequirements,
    ) {}

    public function resolve(string $mediaRef, ?string $preset = null): ?ResolvedMediaData
    {
        $normalizedRef = trim($mediaRef);

        if ($normalizedRef === '') {
            return null;
        }

        $resolvedPreset = $this->resolvePreset($preset);
        $urls = $this->fetchUrls($normalizedRef, $resolvedPreset);

        if ($urls === []) {
            return null;
        }

        return $this->buildResolvedMedia($normalizedRef, $resolvedPreset, $urls);
    }

    public function resolveMany(array $references): array
    {
        $results = [];

        foreach ($references as $reference) {
            $this->appendResolvedReference($reference, $results);
        }

        return $results;
    }

    public function store(string|SplFileInfo $source, ?string $preset = null): StoredMediaData
    {
        if (! $this->uploadsEnabled()) {
            throw ContentMediaException::uploadsDisabled();
        }

        if ($this->isEmptySource($source)) {
            throw ContentMediaException::invalidSource('Media source cannot be empty.');
        }

        $stored = $this->storeViaImages($source, $this->resolvePreset($preset));

        return $this->buildStoredMedia($stored);
    }

    public function delete(string $mediaRef, ?string $preset = null): void
    {
        $normalizedRef = trim($mediaRef);

        if ($normalizedRef === '') {
            return;
        }

        try {
            $this->images->delete($normalizedRef, $this->resolvePreset($preset));
        } catch (InvalidArgumentException|RuntimeException) {
            // Post-commit media cleanup is intentionally idempotent for stale or invalid references.
        }
    }

    public function requirements(?string $preset = null): ?MediaRequirementsData
    {
        return $this->presetRequirements->forPreset($this->resolvePreset($preset));
    }

    /**
     * @param  array{media_ref: string, preset?: string|null}  $reference
     * @param  array<string, ResolvedMediaData>  $results
     */
    private function appendResolvedReference(array $reference, array &$results): void
    {
        $mediaRef = trim($reference['media_ref']);

        if ($this->shouldSkipBatchEntry($mediaRef, $results)) {
            return;
        }

        $resolved = $this->resolve($mediaRef, $reference['preset'] ?? null);

        if ($resolved !== null) {
            $results[$mediaRef] = $resolved;
        }
    }

    /**
     * @param  array<string, ResolvedMediaData>  $results
     */
    private function shouldSkipBatchEntry(string $mediaRef, array $results): bool
    {
        return $mediaRef === '' || array_key_exists($mediaRef, $results);
    }

    private function storeViaImages(string|SplFileInfo $source, string $preset): StoredImage
    {
        try {
            return $this->images->store($source, $preset);
        } catch (ImageRejected $exception) {
            throw ContentMediaException::rejected($exception->reason);
        } catch (InvalidArgumentException|RuntimeException $exception) {
            throw ContentMediaException::storageFailed($exception->getMessage());
        }
    }

    private function buildStoredMedia(StoredImage $stored): StoredMediaData
    {
        $urls = $this->fetchUrls($stored->directory, $stored->preset);
        $masterWidth = array_key_last($urls);

        return new StoredMediaData(
            mediaRef: $stored->directory,
            preset: $stored->preset,
            url: $masterWidth !== null ? $urls[$masterWidth] : '',
            srcset: $urls === [] ? null : $this->formatSrcset($urls),
            width: $stored->width,
            height: $stored->height,
            mimeType: 'image/webp',
        );
    }

    /**
     * @param  non-empty-array<int, string>  $urls
     */
    private function buildResolvedMedia(string $mediaRef, string $preset, array $urls): ResolvedMediaData
    {
        $masterWidth = array_key_last($urls);

        return new ResolvedMediaData(
            mediaRef: $mediaRef,
            preset: $preset,
            url: $urls[$masterWidth],
            srcset: $this->formatSrcset($urls),
            width: $masterWidth,
            height: null,
            mimeType: 'image/webp',
        );
    }

    /**
     * @return array<int, string>
     */
    private function fetchUrls(string $mediaRef, string $preset): array
    {
        try {
            return $this->images->urls($mediaRef, $preset);
        } catch (InvalidArgumentException) {
            return [];
        }
    }

    /**
     * @param  array<int, string>  $urls
     */
    private function formatSrcset(array $urls): string
    {
        $candidates = [];

        foreach ($urls as $width => $url) {
            $candidates[] = "{$url} {$width}w";
        }

        return implode(', ', $candidates);
    }

    private function resolvePreset(?string $preset): string
    {
        $explicit = $this->normalizePreset($preset);

        if ($explicit !== null) {
            return $explicit;
        }

        return $this->normalizePreset(config('content.media.default_preset', 'image')) ?? 'image';
    }

    private function normalizePreset(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private function uploadsEnabled(): bool
    {
        return config('content.media.uploads_enabled', true) === true;
    }

    private function isEmptySource(string|SplFileInfo $source): bool
    {
        return is_string($source) && $source === '';
    }
}
