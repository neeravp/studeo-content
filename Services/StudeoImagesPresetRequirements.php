<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Images\Exceptions\UnknownPreset;
use Studeo\Images\Presets;

final readonly class StudeoImagesPresetRequirements
{
    /**
     * @var array<string, string>
     */
    private const array FORMAT_MIME_TYPES = [
        'jpeg' => 'image/jpeg',
        'jpg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'avif' => 'image/avif',
        'heic' => 'image/heic',
        'heif' => 'image/heif',
    ];

    public function __construct(
        private Presets $presets,
    ) {}

    public function forPreset(string $presetName): ?MediaRequirementsData
    {
        try {
            $preset = $this->presets->named($presetName);
        } catch (UnknownPreset) {
            return null;
        }

        return new MediaRequirementsData(
            maxBytes: $preset->maxBytes,
            accept: $this->mapAcceptedMimeTypes($preset->accept),
        );
    }

    /**
     * @param  list<string>  $tokens
     * @return list<string>
     */
    private function mapAcceptedMimeTypes(array $tokens): array
    {
        $mapped = array_map($this->tokenToMimeType(...), $tokens);
        $filtered = array_filter($mapped, is_string(...));

        return array_values(array_unique($filtered));
    }

    private function tokenToMimeType(string $token): ?string
    {
        $normalized = strtolower(trim($token));

        if ($normalized === '') {
            return null;
        }

        if (str_contains($normalized, '/')) {
            return $normalized;
        }

        return self::FORMAT_MIME_TYPES[$normalized] ?? "image/{$normalized}";
    }
}
