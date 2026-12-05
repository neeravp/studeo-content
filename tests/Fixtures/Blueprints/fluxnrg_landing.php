<?php

declare(strict_types=1);

use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;

return DocumentBlueprint::make('fluxnrg.landing')
    ->capabilities(ContentCapabilities::locked())
    ->section('hero', static function (SectionBlueprint $section): void {
        $section
            ->variant('dark')
            ->eyebrow('Renewable Energy')
            ->heading('Clean power engineered for scale')
            ->article('intro', static function (ArticleBlueprint $article): void {
                $article
                    ->layout('split')
                    ->slot('main', static function (ArticleBlueprint $slot): void {
                        $slot->text('headline', [
                            'title' => 'FluxNRG Platform',
                            'content' => '<p>Grid-ready <strong>microgrids</strong>.</p>',
                            'format' => TextFormat::Html->value,
                        ]);
                    })
                    ->slot('media', static function (ArticleBlueprint $slot): void {
                        $slot->image('hero_visual', [
                            'media_ref' => null,
                            'alt_text' => 'FluxNRG solar array',
                            'focal_x' => 50.0,
                            'focal_y' => 45.0,
                        ]);
                    })
                    ->slot('actions', static function (ArticleBlueprint $slot): void {
                        $slot->cta('primary_cta', [
                            'label' => 'Request a Proposal',
                            'url' => '/contact',
                            'target' => CtaTarget::Self->value,
                            'variant' => 'primary',
                        ]);
                    });
            });
    })
    ->section('pillars', static function (SectionBlueprint $section): void {
        $section
            ->heading('Core Capabilities')
            ->repeatableArticle(static function (ArticleBlueprint $article): void {
                $article
                    ->layout('card')
                    ->text('summary', [
                        'title' => 'Pillar Title',
                        'content' => 'Describe this energy capability.',
                        'format' => TextFormat::Plain->value,
                    ])
                    ->image('thumbnail', [
                        'media_ref' => null,
                        'alt_text' => '',
                    ])
                    ->cta('learn_more', [
                        'label' => 'Explore',
                        'url' => '/solutions',
                    ]);
            }, min: 1, max: 4);
    });
