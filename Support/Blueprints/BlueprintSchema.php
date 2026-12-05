<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Support\Keys;

final class BlueprintSchema
{
    public const string BLUEPRINT_KEY_PATTERN = '/\A[a-z0-9]+(?:[-_.][a-z0-9]+)*\z/';

    public const int MAX_BLUEPRINT_KEY_LENGTH = 120;

    public static function assertBlueprintKey(string $key): void
    {
        if (! self::isValidBlueprintKey($key)) {
            throw InvalidBlueprintException::invalidKey($key);
        }
    }

    public static function assertSegmentKey(string $key): void
    {
        if (! Keys::isValidSegment($key)) {
            throw InvalidBlueprintException::invalidKey($key);
        }
    }

    public static function assertSlotName(string $slot): void
    {
        if (! Keys::isValidSlot($slot)) {
            throw InvalidBlueprintException::invalidShape("Invalid slot name [{$slot}]");
        }
    }

    public static function assertLayoutName(string $layout): void
    {
        if (! Keys::isValidSegment($layout, 100)) {
            throw InvalidBlueprintException::invalidShape("Invalid article layout [{$layout}]");
        }
    }

    public static function assertBlockType(string $type): void
    {
        if (! Keys::isValidSegment($type, Keys::MAX_SLOT_LENGTH)) {
            throw InvalidBlueprintException::invalidShape("Invalid block type [{$type}]");
        }
    }

    public static function assertRepeatableBounds(int $min, ?int $max): void
    {
        if (self::hasNegativeBounds($min, $max)) {
            throw InvalidBlueprintException::invalidShape('Repeatable article bounds must be non-negative');
        }

        if (self::isMinAboveMax($min, $max)) {
            throw InvalidBlueprintException::invalidRepeatableBounds($min, (int) $max);
        }
    }

    /**
     * @param  array<string, mixed>  $defaults
     * @return array<string, mixed>
     */
    public static function normalizeBlockDefaults(string $type, array $defaults): array
    {
        return BlueprintDefaultsValidator::normalize($type, $defaults);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function requireString(array $data, string $key, string $context): string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value)) {
            throw InvalidBlueprintException::invalidShape("{$context} requires a string [{$key}]");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function optionalString(array $data, string $key, string $context): ?string
    {
        $value = $data[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            throw InvalidBlueprintException::invalidShape("{$context} [{$key}] must be a string or null");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function optionalBool(array $data, string $key, bool $default, string $context): bool
    {
        if (! array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];

        if (! is_bool($value)) {
            throw InvalidBlueprintException::invalidShape("{$context} [{$key}] must be boolean");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function optionalInt(array $data, string $key, int $default, string $context): int
    {
        if (! array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];

        if (! is_int($value)) {
            throw InvalidBlueprintException::invalidShape("{$context} [{$key}] must be an integer");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function optionalNullableInt(array $data, string $key, string $context): ?int
    {
        $value = $data[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_int($value)) {
            throw InvalidBlueprintException::invalidShape("{$context} [{$key}] must be an integer or null");
        }

        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function optionalAssoc(array $data, string $key, string $context): array
    {
        if (self::isMissingOrNull($data, $key)) {
            return [];
        }

        $value = $data[$key];

        if (! self::isAssocArray($value)) {
            throw InvalidBlueprintException::invalidShape("{$context} [{$key}] must be an object/associative array");
        }

        /** @var array<string, mixed> $value */
        return $value;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array<string, mixed>>
     */
    public static function optionalAssocList(array $data, string $key, string $context): array
    {
        if (self::isMissingOrNull($data, $key)) {
            return [];
        }

        $value = $data[$key];

        if (! self::isListArray($value)) {
            throw InvalidBlueprintException::invalidShape("{$context} [{$key}] must be a list");
        }

        /** @var list<mixed> $value */
        return self::ensureAssocItems($value, $context, $key);
    }

    /**
     * @param  list<mixed>  $items
     * @return list<array<string, mixed>>
     */
    private static function ensureAssocItems(array $items, string $context, string $key): array
    {
        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                throw InvalidBlueprintException::invalidShape("{$context} [{$key}] entries must be arrays");
            }

            /** @var array<string, mixed> $item */
            $normalized[] = $item;
        }

        return $normalized;
    }

    private static function isValidBlueprintKey(string $key): bool
    {
        return $key !== ''
            && strlen($key) <= self::MAX_BLUEPRINT_KEY_LENGTH
            && preg_match(self::BLUEPRINT_KEY_PATTERN, $key) === 1;
    }

    private static function hasNegativeBounds(int $min, ?int $max): bool
    {
        return $min < 0 || ($max !== null && $max < 0);
    }

    private static function isMinAboveMax(int $min, ?int $max): bool
    {
        return $max !== null && $min > $max;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function isMissingOrNull(array $data, string $key): bool
    {
        return ! array_key_exists($key, $data) || $data[$key] === null;
    }

    private static function isListArray(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }

    private static function isAssocArray(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }
}
