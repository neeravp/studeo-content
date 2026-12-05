<?php

declare(strict_types=1);

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Translation\PotentiallyTranslatedString;
use Studeo\Content\Rules\ContentKeyRule;
use Studeo\Content\Rules\ContentTypeKeyRule;
use Studeo\Content\Rules\DotPathRule;
use Studeo\Content\Rules\FocalCoordinateRule;
use Studeo\Content\Rules\SafeUrlRule;
use Studeo\Content\Rules\SlotNameRule;

it('marks all format validation rules final, stateless, and free of database queries', function (): void {
    $rules = [
        new ContentKeyRule,
        new SlotNameRule,
        new DotPathRule,
        new SafeUrlRule,
        new FocalCoordinateRule,
        new ContentTypeKeyRule,
    ];

    foreach ($rules as $rule) {
        $reflection = new ReflectionClass($rule);

        expect($reflection->isFinal())->toBeTrue()
            ->and($rule)->toBeInstanceOf(ValidationRule::class);
    }

    DB::enableQueryLog();
    DB::flushQueryLog();

    Validator::make(
        [
            'key' => 'hero_banner-1',
            'slot' => 'col_1',
            'path' => 'hero.intro.body',
            'url' => 'https://example.test/docs',
            'focal' => 50.25,
            'type' => 'custom_gallery',
        ],
        [
            'key' => [new ContentKeyRule],
            'slot' => [new SlotNameRule],
            'path' => [new DotPathRule],
            'url' => [new SafeUrlRule],
            'focal' => [new FocalCoordinateRule],
            'type' => [new ContentTypeKeyRule],
        ],
    )->passes();

    expect(DB::getQueryLog())->toBeEmpty();
});

it('validates ContentKeyRule, SlotNameRule, DotPathRule, and ContentTypeKeyRule formats', function (): void {
    $keyRule = new ContentKeyRule;
    foreach (['hero', 'hero_banner-1', str_repeat('a', 100)] as $valid) {
        expect(Validator::make(['v' => $valid], ['v' => [$keyRule]])->passes())->toBeTrue();
    }
    foreach (['Hero', 'a.b', '-hero', 'hero_', str_repeat('a', 101), 123] as $invalid) {
        expect(Validator::make(['v' => $invalid], ['v' => [$keyRule]])->fails())->toBeTrue();
    }

    $emptyFailed = false;
    $keyRule->validate('v', '', static function (string $message) use (&$emptyFailed): PotentiallyTranslatedString {
        $emptyFailed = true;

        return new PotentiallyTranslatedString($message, app('translator'));
    });
    expect($emptyFailed)->toBeTrue();

    $slotRule = new SlotNameRule;
    foreach (['default', 'col_1', str_repeat('s', 60)] as $valid) {
        expect(Validator::make(['v' => $valid], ['v' => [$slotRule]])->passes())->toBeTrue();
    }
    foreach ([str_repeat('s', 61), 'col.1', 'Main', 42] as $invalid) {
        expect(Validator::make(['v' => $invalid], ['v' => [$slotRule]])->fails())->toBeTrue();
    }

    $pathRule = new DotPathRule;
    foreach (['hero', 'hero.intro', 'hero.intro.body'] as $valid) {
        expect(Validator::make(['v' => $valid], ['v' => [$pathRule]])->passes())->toBeTrue();
    }
    foreach (['a.b.c.d', 'a..b', 'Hero.intro', 99] as $invalid) {
        expect(Validator::make(['v' => $invalid], ['v' => [$pathRule]])->fails())->toBeTrue();
    }

    expect(Validator::make(['v' => 'a.b.c.d'], ['v' => [new DotPathRule(4)]])->passes())->toBeTrue()
        ->and(Validator::make(['v' => 'a.b.c'], ['v' => [new DotPathRule(2)]])->fails())->toBeTrue();

    $typeRule = new ContentTypeKeyRule;
    foreach (['text', 'custom_gallery'] as $valid) {
        expect(Validator::make(['v' => $valid], ['v' => [$typeRule]])->passes())->toBeTrue();
    }
    foreach ([str_repeat('t', 61), 'custom.gallery', 'Text', 10] as $invalid) {
        expect(Validator::make(['v' => $invalid], ['v' => [$typeRule]])->fails())->toBeTrue();
    }
    expect(Validator::make(['v' => str_repeat('t', 12)], ['v' => [new ContentTypeKeyRule(10)]])->fails())->toBeTrue()
        ->and(Validator::make(['v' => str_repeat('t', 10)], ['v' => [new ContentTypeKeyRule(10)]])->passes())->toBeTrue();
});

it('validates SafeUrlRule and FocalCoordinateRule edge cases', function (): void {
    $urlRule = new SafeUrlRule;
    foreach (['https://example.test', 'http://example.test/a', 'mailto:hi@example.test', 'tel:+15551234567', '/about', '#section'] as $valid) {
        expect(Validator::make(['v' => $valid], ['v' => [$urlRule]])->passes())->toBeTrue();
    }
    foreach ([
        'javascript:alert(1)',
        'data:text/html,x',
        '//evil.test',
        'ftp://a.test',
        'https://example.test/'.str_repeat('a', 2048),
        ' https://example.test',
        123,
    ] as $invalid) {
        expect(Validator::make(['v' => $invalid], ['v' => [$urlRule]])->fails())->toBeTrue();
    }

    $focalRule = new FocalCoordinateRule;
    foreach ([0, 0.0, 50, 50.25, 100, '0', '50.5', '100.00'] as $valid) {
        expect(Validator::make(['v' => $valid], ['v' => [$focalRule]])->passes())->toBeTrue();
    }
    foreach ([-0.01, 100.01, '-1', '100.5', ' 50', 'abc', true, false, NAN, INF, []] as $invalid) {
        expect(Validator::make(['v' => $invalid], ['v' => [$focalRule]])->fails())->toBeTrue();
    }
});
