<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

use BackedEnum;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Exceptions\InvalidBlueprintException;

final class BlueprintDefaultsValidator
{
    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    public static function normalize(string $type, array $defaults): array
    {
        self::validate($type, $defaults);

        /** @var array<string, mixed> $normalized */
        $normalized = self::normalizeValue($defaults);

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $defaults
     */
    private static function validate(string $type, array $defaults): void
    {
        self::validateTextFormat($type, $defaults);
        self::validateCtaTarget($type, $defaults);
        self::validateListItems($type, $defaults);
    }

    /**
     * @param  array<string, mixed>  $defaults
     */
    private static function validateTextFormat(string $type, array $defaults): void
    {
        if ($type !== 'text') {
            return;
        }

        if (array_key_exists('format', $defaults)) {
            self::assertEnumOrValue($defaults['format'], TextFormat::class, 'text format');
        }
    }

    /**
     * @param  array<string, mixed>  $defaults
     */
    private static function validateCtaTarget(string $type, array $defaults): void
    {
        if ($type !== 'cta') {
            return;
        }

        if (self::hasNonNullKey($defaults, 'target')) {
            self::assertEnumOrValue($defaults['target'], CtaTarget::class, 'cta target');
        }
    }

    /**
     * @param  array<string, mixed>  $defaults
     */
    private static function validateListItems(string $type, array $defaults): void
    {
        if ($type !== 'list') {
            return;
        }

        if (array_key_exists('items', $defaults)) {
            self::assertListItemsShape($defaults['items']);
        }
    }

    /**
     * @param  class-string<BackedEnum>  $enumClass
     */
    private static function assertEnumOrValue(mixed $value, string $enumClass, string $label): void
    {
        if ($value instanceof $enumClass) {
            return;
        }

        if (self::isValidBackedValue($value, $enumClass)) {
            return;
        }

        throw InvalidBlueprintException::invalidShape("Invalid {$label} in blueprint block defaults");
    }

    private static function assertListItemsShape(mixed $items): void
    {
        if (! self::isList($items)) {
            throw InvalidBlueprintException::invalidShape('List block defaults [items] must be a list');
        }

        foreach ($items as $item) {
            self::assertListItemEntry($item);
        }
    }

    private static function assertListItemEntry(mixed $item): void
    {
        if (! is_array($item)) {
            throw InvalidBlueprintException::invalidShape('Each list block starter item must be an array');
        }

        if (array_key_exists('children', $item)) {
            self::assertListItemsShape($item['children']);
        }
    }

    private static function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof BackedEnum) {
            return $value->value;
        }

        if (is_array($value)) {
            return array_map(self::normalizeValue(...), $value);
        }

        return $value;
    }

    /**
     * @param  class-string<BackedEnum>  $enumClass
     */
    private static function isValidBackedValue(mixed $value, string $enumClass): bool
    {
        return is_string($value) && $enumClass::tryFrom($value) !== null;
    }

    /**
     * @phpstan-assert-if-true list<mixed> $value
     */
    private static function isList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function hasNonNullKey(array $data, string $key): bool
    {
        return array_key_exists($key, $data) && $data[$key] !== null;
    }
}
