<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

use Studeo\Content\Exceptions\InvalidBlueprintException;

final class BlueprintFieldSchema
{
    /** @var list<string> */
    public const array SECTION_FIELDS = ['eyebrow', 'heading', 'subheading', 'icon', 'variant'];

    /** @var list<string> */
    public const array ARTICLE_FIELDS = ['eyebrow', 'heading', 'subheading', 'icon', 'layout', 'variant'];

    /** @var array<string, list<string>> */
    public const array BLOCK_FIELDS = [
        'text' => ['title', 'format', 'content'],
        'cta' => ['label', 'url', 'target', 'variant', 'icon'],
        'image' => ['media_ref', 'media_preset', 'alt_text', 'title', 'caption', 'link_url', 'focal_x', 'focal_y', 'frame', 'lightbox'],
        'list' => ['title', 'intro', 'outro', 'variant', 'items.label', 'items.body', 'items.url', 'items.icon'],
        'embed' => ['provider', 'reference', 'params'],
    ];

    /**
     * @param  array<array-key, mixed>|null  $fields
     * @return list<string>|null
     */
    public static function normalizeSectionFields(?array $fields): ?array
    {
        return self::normalizeFields($fields, self::SECTION_FIELDS, 'Section');
    }

    /**
     * @param  array<array-key, mixed>|null  $fields
     * @return list<string>|null
     */
    public static function normalizeArticleFields(?array $fields): ?array
    {
        return self::normalizeFields($fields, self::ARTICLE_FIELDS, 'Article');
    }

    /**
     * @param  array<array-key, mixed>|null  $fields
     * @return list<string>|null
     */
    public static function normalizeBlockFields(string $type, ?array $fields): ?array
    {
        $allowed = self::BLOCK_FIELDS[$type] ?? null;

        return self::normalizeFields($fields, $allowed, "Block [{$type}]");
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<string>|null
     */
    public static function optionalFieldList(array $data, string $context, ?string $blockType = null): ?array
    {
        if (! array_key_exists('editable_fields', $data) || $data['editable_fields'] === null) {
            return null;
        }

        $raw = $data['editable_fields'];

        if (self::isInvalidFieldList($raw)) {
            throw InvalidBlueprintException::invalidShape("{$context} [editable_fields] must be a list of strings or null");
        }

        return match ($context) {
            'Section' => self::normalizeSectionFields($raw),
            'Article' => self::normalizeArticleFields($raw),
            default => self::normalizeBlockFields((string) ($blockType ?? 'text'), $raw),
        };
    }

    /**
     * @return list<string>
     */
    public static function declaredStructuralFields(?string $eyebrow, ?string $heading, ?string $subheading, ?string $icon): array
    {
        $candidates = [
            'eyebrow' => $eyebrow,
            'heading' => $heading,
            'subheading' => $subheading,
            'icon' => $icon,
        ];

        $fields = [];

        foreach ($candidates as $field => $value) {
            if (self::isFilled($value)) {
                $fields[] = $field;
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return list<string>|null
     */
    public static function declaredBlockFields(string $type, array $defaults): ?array
    {
        return match ($type) {
            'text' => self::declaredTextFields($defaults),
            'cta' => self::declaredCtaFields($defaults),
            'image' => self::declaredImageFields($defaults),
            'list' => self::declaredListFields($defaults),
            default => null,
        };
    }

    /**
     * @param  array<array-key, mixed>|null  $fields
     * @param  list<string>|null  $allowed
     * @return list<string>|null
     */
    private static function normalizeFields(?array $fields, ?array $allowed, string $context): ?array
    {
        if ($fields === null) {
            return null;
        }

        $normalized = [];

        foreach ($fields as $field) {
            $normalized[] = self::validateFieldEntry($field, $allowed, $context);
        }

        return array_values(array_unique($normalized));
    }

    /**
     * @param  list<string>|null  $allowed
     */
    private static function validateFieldEntry(mixed $field, ?array $allowed, string $context): string
    {
        if (! self::isFilled($field)) {
            throw InvalidBlueprintException::invalidShape("{$context} [editable_fields] entries must be non-empty strings");
        }

        /** @var string $field */
        $trimmed = trim($field);

        if (self::isUnsupportedField($trimmed, $allowed)) {
            throw InvalidBlueprintException::invalidShape("{$context} [editable_fields] contains unsupported field [{$trimmed}]");
        }

        return $trimmed;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private static function declaredTextFields(array $defaults): array
    {
        $fields = [];

        if (self::isFilled($defaults['title'] ?? null)) {
            $fields[] = 'title';
        }

        $fields[] = 'content';

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private static function declaredCtaFields(array $defaults): array
    {
        $fields = ['label', 'url'];

        if (self::isFilled($defaults['icon'] ?? null)) {
            $fields[] = 'icon';
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private static function declaredImageFields(array $defaults): array
    {
        $fields = ['media_ref', 'alt_text'];

        foreach (['title', 'caption', 'link_url'] as $optional) {
            if (self::isFilled($defaults[$optional] ?? null)) {
                $fields[] = $optional;
            }
        }

        $fields[] = 'focal_x';
        $fields[] = 'focal_y';

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private static function declaredListFields(array $defaults): array
    {
        $fields = [];

        foreach (['title', 'intro', 'outro'] as $optional) {
            if (self::isFilled($defaults[$optional] ?? null)) {
                $fields[] = $optional;
            }
        }

        $fields[] = 'items.label';

        foreach (self::declaredListItemOptionalFields($defaults) as $itemField) {
            $fields[] = $itemField;
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return list<string>
     */
    private static function declaredListItemOptionalFields(array $defaults): array
    {
        $items = is_array($defaults['items'] ?? null) ? $defaults['items'] : [];
        $found = [];

        foreach (['body', 'url', 'icon'] as $key) {
            if (self::anyListItemHasFilledKey($items, $key)) {
                $found[] = "items.{$key}";
            }
        }

        return $found;
    }

    /**
     * @param  array<array-key, mixed>  $items
     */
    private static function anyListItemHasFilledKey(array $items, string $key): bool
    {
        foreach ($items as $item) {
            if (self::itemHasFilledKey($item, $key)) {
                return true;
            }
        }

        return false;
    }

    private static function isInvalidFieldList(mixed $raw): bool
    {
        return ! is_array($raw) || ! array_is_list($raw);
    }

    /**
     * @param  list<string>|null  $allowed
     */
    private static function isUnsupportedField(string $field, ?array $allowed): bool
    {
        return $allowed !== null && ! in_array($field, $allowed, true);
    }

    private static function itemHasFilledKey(mixed $item, string $key): bool
    {
        return is_array($item) && self::isFilled($item[$key] ?? null);
    }

    private static function isFilled(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
