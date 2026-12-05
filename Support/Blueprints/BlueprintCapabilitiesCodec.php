<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

use InvalidArgumentException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Support\ContentCapabilities;

final class BlueprintCapabilitiesCodec
{
    /**
     * @return array<string, mixed>
     */
    public static function toArray(ContentCapabilities $capabilities): array
    {
        return [
            'can_edit_content' => $capabilities->canEditContent,
            'can_add_sections' => $capabilities->canAddSections,
            'can_reorder_sections' => $capabilities->canReorderSections,
            'can_delete_sections' => $capabilities->canDeleteSections,
            'can_change_section_variant' => $capabilities->canChangeSectionVariant,
            'can_add_articles' => $capabilities->canAddArticles,
            'can_reorder_articles' => $capabilities->canReorderArticles,
            'can_delete_articles' => $capabilities->canDeleteArticles,
            'can_change_article_layout' => $capabilities->canChangeArticleLayout,
            'can_add_blocks' => $capabilities->canAddBlocks,
            'can_reorder_blocks' => $capabilities->canReorderBlocks,
            'can_delete_blocks' => $capabilities->canDeleteBlocks,
            'allowed_block_types' => $capabilities->allowedBlockTypes,
            'allowed_layouts' => $capabilities->allowedLayouts,
            'allowed_variants' => $capabilities->allowedVariants,
            'min_articles' => $capabilities->minArticles,
            'max_articles' => $capabilities->maxArticles,
            'can_toggle_visibility' => $capabilities->canToggleVisibility,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): ContentCapabilities
    {
        $base = self::resolvePreset($data);
        $minArticles = self::optionalIntOverride($data, 'min_articles', $base->minArticles);
        $maxArticles = self::optionalIntOverride($data, 'max_articles', $base->maxArticles);

        try {
            return new ContentCapabilities(
                canEditContent: BlueprintSchema::optionalBool($data, 'can_edit_content', $base->canEditContent, 'Capabilities'),
                canAddSections: BlueprintSchema::optionalBool($data, 'can_add_sections', $base->canAddSections, 'Capabilities'),
                canReorderSections: BlueprintSchema::optionalBool($data, 'can_reorder_sections', $base->canReorderSections, 'Capabilities'),
                canDeleteSections: BlueprintSchema::optionalBool($data, 'can_delete_sections', $base->canDeleteSections, 'Capabilities'),
                canChangeSectionVariant: BlueprintSchema::optionalBool($data, 'can_change_section_variant', $base->canChangeSectionVariant, 'Capabilities'),
                canAddArticles: BlueprintSchema::optionalBool($data, 'can_add_articles', $base->canAddArticles, 'Capabilities'),
                canReorderArticles: BlueprintSchema::optionalBool($data, 'can_reorder_articles', $base->canReorderArticles, 'Capabilities'),
                canDeleteArticles: BlueprintSchema::optionalBool($data, 'can_delete_articles', $base->canDeleteArticles, 'Capabilities'),
                canChangeArticleLayout: BlueprintSchema::optionalBool($data, 'can_change_article_layout', $base->canChangeArticleLayout, 'Capabilities'),
                canAddBlocks: BlueprintSchema::optionalBool($data, 'can_add_blocks', $base->canAddBlocks, 'Capabilities'),
                canReorderBlocks: BlueprintSchema::optionalBool($data, 'can_reorder_blocks', $base->canReorderBlocks, 'Capabilities'),
                canDeleteBlocks: BlueprintSchema::optionalBool($data, 'can_delete_blocks', $base->canDeleteBlocks, 'Capabilities'),
                allowedBlockTypes: self::optionalStringList($data, 'allowed_block_types', $base->allowedBlockTypes),
                allowedLayouts: self::optionalStringList($data, 'allowed_layouts', $base->allowedLayouts),
                allowedVariants: self::optionalStringList($data, 'allowed_variants', $base->allowedVariants),
                minArticles: $minArticles,
                maxArticles: $maxArticles,
                canToggleVisibility: BlueprintSchema::optionalBool($data, 'can_toggle_visibility', $base->canToggleVisibility, 'Capabilities'),
            );
        } catch (InvalidArgumentException $exception) {
            throw InvalidBlueprintException::invalidShape($exception->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function resolvePreset(array $data): ContentCapabilities
    {
        if (self::isMissingPreset($data)) {
            return ContentCapabilities::locked();
        }

        $preset = $data['preset'];

        return match ($preset) {
            'locked' => ContentCapabilities::locked(),
            'freeform' => ContentCapabilities::freeform(),
            'repeatable_articles' => ContentCapabilities::repeatableArticles(),
            default => throw InvalidBlueprintException::invalidShape('Unknown capabilities preset'),
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function isMissingPreset(array $data): bool
    {
        return ! array_key_exists('preset', $data) || $data['preset'] === null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function optionalIntOverride(array $data, string $key, ?int $default): ?int
    {
        if (! array_key_exists($key, $data)) {
            return $default;
        }

        return BlueprintSchema::optionalNullableInt($data, $key, 'Capabilities');
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>|null  $default
     * @return list<string>|null
     */
    private static function optionalStringList(array $data, string $key, ?array $default): ?array
    {
        if (! array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];

        if ($value === null) {
            return null;
        }

        if (! is_array($value)) {
            throw InvalidBlueprintException::invalidShape("Capabilities [{$key}] must be a list of strings or null");
        }

        return self::validatedStringItems($value, $key);
    }

    /**
     * @param  array<array-key, mixed>  $items
     * @return list<string>
     */
    private static function validatedStringItems(array $items, string $key): array
    {
        $strings = [];

        foreach ($items as $item) {
            if (! self::isNonEmptyString($item)) {
                throw InvalidBlueprintException::invalidShape("Capabilities [{$key}] must contain non-empty strings");
            }

            /** @var non-empty-string $item */
            $strings[] = $item;
        }

        return $strings;
    }

    private static function isNonEmptyString(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
