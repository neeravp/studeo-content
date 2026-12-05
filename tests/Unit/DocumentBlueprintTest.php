<?php

declare(strict_types=1);

use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\BlockBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;

it('builds DocumentBlueprint fluently and preserves full structure across toArray and fromArray', function (): void {
    $blueprint = DocumentBlueprint::make('site.landing_v1')
        ->capabilities(ContentCapabilities::locked(canEditContent: true))
        ->section('hero', static function (SectionBlueprint $section): void {
            $section
                ->variant('brand_dark')
                ->eyebrow('Welcome')
                ->heading('Build Structured Sites')
                ->subheading('Headless content architecture')
                ->icon('sparkles')
                ->visible(true)
                ->article('intro', static function (ArticleBlueprint $article): void {
                    $article
                        ->layout('split')
                        ->variant('elevated')
                        ->eyebrow('01')
                        ->heading('Hero Article')
                        ->subheading('Primary band')
                        ->icon('layers')
                        ->visible(true)
                        ->slot('main', static function (ArticleBlueprint $slot): void {
                            $slot
                                ->text('headline', [
                                    'title' => 'Hero',
                                    'content' => 'Hello world',
                                    'format' => TextFormat::Markdown->value,
                                ])
                                ->list('points', [
                                    'title' => 'Highlights',
                                    'variant' => 'cards',
                                    'items' => [['label' => 'Fast', 'children' => [['label' => 'Zero N+1']]]],
                                ]);
                        })
                        ->slot('media', static function (ArticleBlueprint $slot): void {
                            $slot->image('photo', [
                                'media_ref' => null,
                                'alt_text' => 'Hero image',
                                'focal_x' => 50.0,
                                'focal_y' => 50.0,
                            ]);
                        })
                        ->slot('actions', static function (ArticleBlueprint $slot): void {
                            $slot->cta('primary', [
                                'label' => 'Start',
                                'url' => '/start',
                                'target' => CtaTarget::Self->value,
                            ]);
                        })
                        ->embed('map', ['provider' => 'mapbox', 'reference' => 'hq'], 'aside')
                        ->block('stat_card', 'uptime', ['metric' => '99.9%'], 'aside', isVisible: false);
                });
        })
        ->section('team', static function (SectionBlueprint $section): void {
            $section
                ->heading('Leadership')
                ->repeatableArticle(static function (ArticleBlueprint $article): void {
                    $article
                        ->layout('profile_card')
                        ->text('bio', ['content' => 'Bio copy'])
                        ->image('avatar', ['media_ref' => null, 'alt_text' => '']);
                }, min: 1, max: 6);
        });

    $array = $blueprint->toArray();
    $hydrated = DocumentBlueprint::fromArray($array);

    expect($hydrated->key())->toBe('site.landing_v1')
        ->and($hydrated->getCapabilities())->toEqual(ContentCapabilities::locked(canEditContent: true))
        ->and($hydrated->sections())->toHaveCount(2)
        ->and($hydrated->findSection('hero')?->findArticle('intro')?->findBlock('headline')?->slot)->toBe('main')
        ->and($hydrated->findSection('hero')?->findArticle('intro')?->findBlock('photo')?->slot)->toBe('media')
        ->and($hydrated->findSection('hero')?->findArticle('intro')?->findBlock('uptime')?->isVisible)->toBeFalse()
        ->and($hydrated->findSection('team')?->isRepeatable())->toBeTrue()
        ->and($hydrated->findSection('team')?->minArticles())->toBe(1)
        ->and($hydrated->findSection('team')?->maxArticles())->toBe(6)
        ->and($hydrated->findSection('team')?->resolvedCapabilities($hydrated->getCapabilities()))
        ->toEqual(ContentCapabilities::repeatableArticles(minArticles: 1, maxArticles: 6))
        ->and($hydrated->toArray())->toBe($array)
        ->and($hydrated->jsonSerialize())->toBe($array);
});

it('hydrates slots shorthand and supports explicit section capabilities overrides', function (): void {
    $blueprint = DocumentBlueprint::fromArray([
        'key' => 'blog.post',
        'capabilities' => ['preset' => 'freeform', 'allowed_block_types' => ['text', 'image']],
        'sections' => [
            [
                'key' => 'body',
                'capabilities' => ['preset' => 'locked', 'can_edit_content' => true],
                'articles' => [
                    [
                        'key' => 'main',
                        'layout' => 'single_column',
                        'slots' => [
                            'main' => [
                                ['type' => 'text', 'key' => 'copy', 'defaults' => ['content' => 'Hello']],
                            ],
                            'aside' => [
                                ['type' => 'image', 'key' => 'figure', 'defaults' => ['alt_text' => 'Diagram']],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ]);

    $body = $blueprint->findSection('body');
    $main = $body?->findArticle('main');

    expect($blueprint->getCapabilities()->canAddSections)->toBeTrue()
        ->and($blueprint->getCapabilities()->allowedBlockTypes)->toBe(['text', 'image'])
        ->and($body?->resolvedCapabilities($blueprint->getCapabilities())->canAddArticles)->toBeFalse()
        ->and($main?->blocks())->toHaveCount(2)
        ->and($main?->findBlock('copy')?->slot)->toBe('main')
        ->and($main?->findBlock('figure')?->slot)->toBe('aside');
});

it('rejects invalid keys, duplicate keys, bad slots, invalid bounds, and malformed array shapes', function (): void {
    expect(static fn (): DocumentBlueprint => DocumentBlueprint::make('Invalid Key!'))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make(str_repeat('a', 121)))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make('ok')->section('has.dot', static function (): void {}))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make('ok')
            ->section('hero', static function (): void {})
            ->section('hero', static function (): void {}))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make('ok')
            ->section('hero', static function (SectionBlueprint $section): void {
                $section->article('card', static function (): void {})
                    ->article('card', static function (): void {});
            }))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make('ok')
            ->section('hero', static function (SectionBlueprint $section): void {
                $section->article('card', static function (ArticleBlueprint $article): void {
                    $article->text('dup', [], 'main')->image('dup', [], 'aside');
                });
            }))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make('ok')
            ->section('hero', static function (SectionBlueprint $section): void {
                $section->article('card', static function (ArticleBlueprint $article): void {
                    $article->slot('BAD SLOT', static function (): void {});
                });
            }))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make('ok')
            ->section('hero', static function (SectionBlueprint $section): void {
                $section->repeatableArticle(static function (): void {}, min: 4, max: 2);
            }))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::make('ok')
            ->section('hero', static function (SectionBlueprint $section): void {
                $section->repeatableArticle(static function (): void {}, min: 1)
                    ->repeatableArticle(static function (): void {}, min: 2);
            }))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::fromArray(['sections' => []]))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): DocumentBlueprint => DocumentBlueprint::fromArray([
            'key' => 'bad_format',
            'sections' => [[
                'key' => 's',
                'articles' => [[
                    'key' => 'a',
                    'blocks' => [[
                        'type' => 'text',
                        'key' => 't',
                        'defaults' => ['format' => 'rtf'],
                    ]],
                ]],
            ]],
        ]))
        ->toThrow(InvalidBlueprintException::class)
        ->and(static fn (): BlockBlueprint => new BlockBlueprint('INVALID TYPE', 'key'))
        ->toThrow(InvalidBlueprintException::class);
});
