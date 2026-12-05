<?php

declare(strict_types=1);

use Studeo\Content\Support\Keys;
use Studeo\Content\Support\SafeUrls;

it('validates parent-scoped keys and slot identifiers', function (string $value, bool $expectedKey, bool $expectedSlot): void {
    expect(Keys::isValidSegment($value))->toBe($expectedKey)
        ->and(Keys::isValidSlot($value))->toBe($expectedSlot);
})->with([
    'single char' => ['a', true, true],
    'zero char' => ['0', true, true],
    'hyphenated' => ['about-us', true, true],
    'underscored' => ['col_1', true, true],
    'mixed separators' => ['hero_band-2026', true, true],
    'max slot length 60' => [str_repeat('a', 60), true, true],
    'slot overflow 61' => [str_repeat('a', 61), true, false],
    'max key length 100' => [str_repeat('b', 100), true, false],
    'key overflow 101' => [str_repeat('b', 101), false, false],
    'empty string' => ['', false, false],
    'uppercase' => ['Hero', false, false],
    'dot inside segment' => ['hero.cta', false, false],
    'leading hyphen' => ['-hero', false, false],
    'trailing hyphen' => ['hero-', false, false],
    'leading underscore' => ['_hero', false, false],
    'double hyphen' => ['hero--band', false, false],
    'double underscore' => ['col__1', false, false],
    'whitespace' => ['hero band', false, false],
]);

it('throws on invalid key segments and validates dot paths cleanly', function (): void {
    Keys::assertValidSegment('founder');
    Keys::assertValidSegment('col_2', Keys::MAX_SLOT_LENGTH);

    expect(fn () => Keys::assertValidSegment('Founder'))
        ->toThrow(InvalidArgumentException::class, 'Invalid key segment')
        ->and(fn () => Keys::assertValidSegment('bad.key'))
        ->toThrow(InvalidArgumentException::class, 'Invalid key segment');

    expect(Keys::isValidPath('hero'))->toBeTrue()
        ->and(Keys::isValidPath('hero.cta'))->toBeTrue()
        ->and(Keys::isValidPath('about-us.founder.photo'))->toBeTrue()
        ->and(Keys::isValidPath(''))->toBeFalse()
        ->and(Keys::isValidPath('.hero'))->toBeFalse()
        ->and(Keys::isValidPath('hero.'))->toBeFalse()
        ->and(Keys::isValidPath('hero..cta'))->toBeFalse()
        ->and(Keys::isValidPath('Hero.cta'))->toBeFalse()
        ->and(Keys::isValidPath('a.b.c.d'))->toBeFalse()
        ->and(Keys::isValidPath('a.b.c.d', 4))->toBeTrue()
        ->and(Keys::isValidPath('hero', 0))->toBeFalse();

    expect(Keys::parsePath('about-us.founder.photo'))->toBe(['about-us', 'founder', 'photo'])
        ->and(Keys::formatPath('about-us', 'founder', 'photo'))->toBe('about-us.founder.photo')
        ->and(Keys::formatPath('hero'))->toBe('hero');

    expect(fn () => Keys::parsePath('a.b.c.d'))
        ->toThrow(InvalidArgumentException::class, 'Invalid dot path')
        ->and(fn () => Keys::formatPath())
        ->toThrow(InvalidArgumentException::class, 'segments')
        ->and(fn () => Keys::formatPath('a', 'b', 'c', 'd'))
        ->toThrow(InvalidArgumentException::class, 'segments')
        ->and(fn () => Keys::formatPath('hero.nested', 'cta'))
        ->toThrow(InvalidArgumentException::class, 'Invalid key segment');
});

it('accepts safe http, https, mailto, tel, relative paths, and fragment urls', function (string $url): void {
    expect(SafeUrls::ALLOWED_SCHEMES)->toBe(['https', 'http', 'mailto', 'tel'])
        ->and(SafeUrls::isSafe($url))->toBeTrue();

    SafeUrls::assertSafe($url);
})->with([
    'https url' => ['https://example.com'],
    'uppercase https with path and query' => ['HTTPS://Example.COM/programs/stem?term=fall#apply'],
    'http localhost url' => ['http://localhost:8080/preview'],
    'mailto single' => ['mailto:admissions@example.com'],
    'mailto multiple with subject' => ['mailto:hello@example.com,team@example.com?subject=Inquiry'],
    'tel international' => ['tel:+15551234567'],
    'tel formatted' => ['tel:+1 (555) 123-4567'],
    'root path' => ['/'],
    'relative path with fragment' => ['/about-us#founder'],
    'relative path with query' => ['/search?category=design'],
    'bare hash fragment' => ['#'],
    'named fragment' => ['#pricing-tiers'],
]);

it('rejects unsafe schemes, protocol-relative paths, backslashes, whitespace, and malformed urls', function (string $url): void {
    expect(SafeUrls::isSafe($url))->toBeFalse()
        ->and(fn () => SafeUrls::assertSafe($url))->toThrow(InvalidArgumentException::class, 'Unsafe or invalid URL');
})->with([
    'empty string' => [''],
    'whitespace only' => ['   '],
    'leading whitespace' => [' https://example.com'],
    'trailing whitespace' => ['https://example.com '],
    'newline control char' => ["https://example.com\n"],
    'null byte' => ["https://example.com/\x00"],
    'javascript scheme' => ['javascript:alert(1)'],
    'uppercase javascript scheme' => ['JAVASCRIPT:alert(1)'],
    'mixed case javascript scheme' => ['JaVaScRiPt:alert(1)'],
    'data uri' => ['data:text/html,<script>alert(1)</script>'],
    'vbscript uri' => ['vbscript:msgbox(1)'],
    'file uri' => ['file:///etc/passwd'],
    'ftp uri' => ['ftp://example.com/archive.zip'],
    'protocol-relative url' => ['//evil.example/phish'],
    'slash backslash bypass' => ['/\\evil.example'],
    'relative path with whitespace' => ['/about us'],
    'bare relative segment without slash' => ['about-us'],
    'https without double slash' => ['https:evil.example'],
    'https missing host' => ['https:///missing-host'],
    'https backslash' => ['https://evil\\.example'],
    'https space' => ['https://example.com/a b'],
    'empty mailto' => ['mailto:'],
    'mailto missing recipient before query' => ['mailto:?subject=hi'],
    'invalid mailto address' => ['mailto:not-an-email'],
    'mailto trailing comma' => ['mailto:hello@example.com,'],
    'empty tel' => ['tel:'],
    'tel plus only' => ['tel:+'],
    'tel letters' => ['tel:abc'],
    'tel nested scheme' => ['tel:javascript:1'],
    'fragment with space' => ['#bad fragment'],
]);
