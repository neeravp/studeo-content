<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Contracts\Config\Repository as ConfigRepository;
use Studeo\Content\Support\Blueprints\BlueprintFieldSchema;

final class BlueprintFieldOverrideLookup
{
    public function __construct(
        private readonly ConfigRepository $config,
    ) {}

    /**
     * @return array{fields: list<string>|null}|null
     */
    public function forSection(?string $blueprintKey, ?string $sectionKey): ?array
    {
        return $this->find($this->sectionPath($blueprintKey, $sectionKey), 'Section');
    }

    /**
     * @return array{fields: list<string>|null}|null
     */
    public function forArticle(?string $blueprintKey, ?string $sectionKey, ?string $articleKey): ?array
    {
        return $this->find($this->articlePath($blueprintKey, $sectionKey, $articleKey), 'Article');
    }

    /**
     * @return array{fields: list<string>|null}|null
     */
    public function forBlock(?string $blueprintKey, ?string $sectionKey, ?string $articleKey, ?string $blockKey, ?string $blockType): ?array
    {
        return $this->find($this->blockPath($blueprintKey, $sectionKey, $articleKey, $blockKey), 'Block', $blockType);
    }

    /**
     * @return array{fields: list<string>|null}|null
     */
    private function find(?string $path, string $context, ?string $blockType = null): ?array
    {
        if ($path === null) {
            return null;
        }

        $overrides = $this->config->get('content.blueprints.editable_fields', []);

        if ($this->missingOverride($overrides, $path)) {
            return null;
        }

        /** @var array<string, mixed> $overrides */
        return ['fields' => $this->normalizeValue($overrides[$path], $context, $blockType)];
    }

    /**
     * @return list<string>|null
     */
    private function normalizeValue(mixed $value, string $context, ?string $blockType): ?array
    {
        if ($value === null) {
            return null;
        }

        if (! is_array($value)) {
            return [];
        }

        return match ($context) {
            'Section' => BlueprintFieldSchema::normalizeSectionFields($value),
            'Article' => BlueprintFieldSchema::normalizeArticleFields($value),
            default => BlueprintFieldSchema::normalizeBlockFields((string) ($blockType ?? 'text'), $value),
        };
    }

    private function sectionPath(?string $blueprintKey, ?string $sectionKey): ?string
    {
        if (! $this->bothFilled($blueprintKey, $sectionKey)) {
            return null;
        }

        return "{$blueprintKey}.{$sectionKey}";
    }

    private function articlePath(?string $blueprintKey, ?string $sectionKey, ?string $articleKey): ?string
    {
        $prefix = $this->sectionPath($blueprintKey, $sectionKey);

        if (! $this->bothFilled($prefix, $articleKey)) {
            return null;
        }

        return "{$prefix}.{$articleKey}";
    }

    private function blockPath(?string $blueprintKey, ?string $sectionKey, ?string $articleKey, ?string $blockKey): ?string
    {
        $prefix = $this->articlePath($blueprintKey, $sectionKey, $articleKey);

        if (! $this->bothFilled($prefix, $blockKey)) {
            return null;
        }

        return "{$prefix}.{$blockKey}";
    }

    private function missingOverride(mixed $overrides, string $path): bool
    {
        return ! is_array($overrides) || ! array_key_exists($path, $overrides);
    }

    private function bothFilled(?string $a, ?string $b): bool
    {
        return $this->isFilled($a) && $this->isFilled($b);
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private function isFilled(?string $value): bool
    {
        return $value !== null && $value !== '';
    }
}
