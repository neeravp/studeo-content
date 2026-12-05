<?php

declare(strict_types=1);

namespace Studeo\Content\Support;

use InvalidArgumentException;

final class Keys
{
    public const string SEGMENT_PATTERN = '/\A[a-z0-9]+(?:[-_][a-z0-9]+)*\z/';

    public const int MAX_KEY_LENGTH = 100;

    public const int MAX_SLOT_LENGTH = 60;

    public const int MAX_PATH_DEPTH = 3;

    public static function isValidSegment(string $value, int $maxLength = self::MAX_KEY_LENGTH): bool
    {
        return $value !== ''
            && strlen($value) <= $maxLength
            && preg_match(self::SEGMENT_PATTERN, $value) === 1;
    }

    public static function isValidSlot(string $value): bool
    {
        return self::isValidSegment($value, self::MAX_SLOT_LENGTH);
    }

    public static function assertValidSegment(string $value, int $maxLength = self::MAX_KEY_LENGTH): void
    {
        if (self::isValidSegment($value, $maxLength)) {
            return;
        }

        throw new InvalidArgumentException("Invalid key segment [{$value}]: must match lowercase ASCII alphanumeric segments up to {$maxLength} characters.");
    }

    public static function isValidPath(string $path, int $maxDepth = self::MAX_PATH_DEPTH): bool
    {
        if (! self::hasValidPathShape($path, $maxDepth)) {
            return false;
        }

        $segments = explode('.', $path);

        if (count($segments) > $maxDepth) {
            return false;
        }

        return array_all(
            $segments,
            static fn (string $segment): bool => self::isValidSegment($segment),
        );
    }

    /**
     * @return non-empty-list<string>
     */
    public static function parsePath(string $path, int $maxDepth = self::MAX_PATH_DEPTH): array
    {
        if (! self::isValidPath($path, $maxDepth)) {
            throw new InvalidArgumentException("Invalid dot path [{$path}].");
        }

        return explode('.', $path);
    }

    public static function formatPath(string ...$segments): string
    {
        $list = array_values($segments);

        if (! self::hasValidSegmentCount($list)) {
            throw new InvalidArgumentException('Dot path must contain between 1 and '.self::MAX_PATH_DEPTH.' segments.');
        }

        foreach ($list as $segment) {
            self::assertValidSegment($segment);
        }

        return implode('.', $list);
    }

    private static function hasValidPathShape(string $path, int $maxDepth): bool
    {
        return $path !== '' && $maxDepth >= 1;
    }

    /**
     * @param  list<string>  $segments
     */
    private static function hasValidSegmentCount(array $segments): bool
    {
        return $segments !== [] && count($segments) <= self::MAX_PATH_DEPTH;
    }
}
