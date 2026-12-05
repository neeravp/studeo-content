<?php

declare(strict_types=1);

namespace Studeo\Content\Support;

use InvalidArgumentException;

final class SafeUrls
{
    /**
     * @var list<string>
     */
    public const array ALLOWED_SCHEMES = ['https', 'http', 'mailto', 'tel'];

    public static function isSafe(string $url): bool
    {
        if (! self::hasSafeCharacters($url)) {
            return false;
        }

        return match ($url[0]) {
            '#' => self::isSafeFragment($url),
            '/' => self::isSafeRelativePath($url),
            default => self::isSafeSchemeUrl($url),
        };
    }

    public static function assertSafe(string $url): void
    {
        if (self::isSafe($url)) {
            return;
        }

        throw new InvalidArgumentException("Unsafe or invalid URL [{$url}].");
    }

    private static function hasSafeCharacters(string $url): bool
    {
        return $url !== ''
            && $url === trim($url)
            && preg_match('/[\x00-\x1F\x7F]/', $url) !== 1;
    }

    private static function isSafeFragment(string $url): bool
    {
        return preg_match('/\A#[^\s]*\z/', $url) === 1;
    }

    private static function isSafeRelativePath(string $url): bool
    {
        return ! str_starts_with($url, '//')
            && ! str_contains($url, '\\')
            && preg_match('/\s/', $url) !== 1;
    }

    private static function isSafeSchemeUrl(string $url): bool
    {
        if (preg_match('/\A([a-zA-Z][a-zA-Z0-9+.-]*):/', $url, $matches) !== 1) {
            return false;
        }

        return match (strtolower($matches[1])) {
            'http', 'https' => self::isSafeHttpUrl($url),
            'mailto' => self::isSafeMailtoUrl($url),
            'tel' => self::isSafeTelUrl($url),
            default => false,
        };
    }

    private static function isSafeHttpUrl(string $url): bool
    {
        if (! self::hasValidHttpStructure($url)) {
            return false;
        }

        return self::hasNonEmptyHost(parse_url($url));
    }

    private static function hasValidHttpStructure(string $url): bool
    {
        return preg_match('/\Ahttps?:\/\//i', $url) === 1
            && ! str_contains($url, '\\')
            && preg_match('/\s/', $url) !== 1;
    }

    /**
     * @param  array<string, int|string>|false  $parsed
     */
    private static function hasNonEmptyHost(array|false $parsed): bool
    {
        return is_array($parsed)
            && isset($parsed['host'])
            && is_string($parsed['host'])
            && $parsed['host'] !== '';
    }

    private static function isSafeMailtoUrl(string $url): bool
    {
        $withoutScheme = substr($url, strlen('mailto:'));
        $addressList = explode('?', $withoutScheme, 2)[0];

        if ($addressList === '') {
            return false;
        }

        return array_all(
            explode(',', $addressList),
            static fn (string $address): bool => filter_var(trim($address), FILTER_VALIDATE_EMAIL) !== false,
        );
    }

    private static function isSafeTelUrl(string $url): bool
    {
        $number = substr($url, strlen('tel:'));

        return preg_match('/\A\+?[0-9][0-9().\-\s]*\z/', $number) === 1;
    }
}
