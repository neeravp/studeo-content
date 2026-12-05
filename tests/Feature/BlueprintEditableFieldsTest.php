<?php

declare(strict_types=1);

use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\SyncDocumentBlueprintAction;
use Studeo\Content\Actions\UpdateArticleAction;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Actions\UpdateListItemAction;
use Studeo\Content\Actions\UpdateSectionAction;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\ContentCapabilitiesData;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\SyncDocumentBlueprintInput;
use Studeo\Content\Data\UpdateArticleInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Data\UpdateListItemInput;
use Studeo\Content\Data\UpdateSectionInput;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\BlueprintFieldPolicyResolver;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\BlueprintCapabilitiesCodec;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;

function bindAllowAllForEditableFieldsTests(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

it('supports canToggleVisibility in ContentCapabilities and enforces visibility locks on section, article, and block updates', function (): void {
    bindAllowAllForEditableFieldsTests();

    $defaultLocked = ContentCapabilities::locked();
    $strictLocked = ContentCapabilities::locked(canToggleVisibility: false);

    expect($defaultLocked->canToggleVisibility)->toBeTrue()
        ->and($strictLocked->canToggleVisibility)->toBeFalse()
        ->and(ContentCapabilitiesData::fromCapabilities($strictLocked)->toCapabilities()->canToggleVisibility)->toBeFalse()
        ->and(BlueprintCapabilitiesCodec::fromArray(BlueprintCapabilitiesCodec::toArray($strictLocked))->canToggleVisibility)->toBeFalse();

    $blueprint = DocumentBlueprint::make('site.locked_visibility')
        ->capabilities($strictLocked)
        ->section('hero', function (SectionBlueprint $section): void {
            $section->heading('Hero')
                ->article('intro', function (ArticleBlueprint $article): void {
                    $article->text('headline', ['content' => 'Hello']);
                });
        });

    app(BlueprintRegistry::class)->register($blueprint);

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'cms_page',
        'documentable_id' => 'page-vis',
        'blueprint_key' => 'site.locked_visibility',
    ]), 'actor-1');

    app(SyncDocumentBlueprintAction::class)($document, SyncDocumentBlueprintInput::fromValidated([
        'blueprint_key' => 'site.locked_visibility',
    ]), 'actor-1');

    $section = Section::query()->where('document_id', $document->id)->firstOrFail();
    $article = Article::query()->where('section_id', $section->id)->firstOrFail();
    $block = Block::query()->where('article_id', $article->id)->firstOrFail();

    expect(fn () => app(UpdateSectionAction::class)(
        $section,
        UpdateSectionInput::fromValidated(['is_visible' => false]),
        'actor-1',
        $strictLocked,
    ))->toThrow(CapabilityViolationException::class);

    expect(fn () => app(UpdateArticleAction::class)(
        $article,
        UpdateArticleInput::fromValidated(['is_visible' => false]),
        'actor-1',
        $strictLocked,
    ))->toThrow(CapabilityViolationException::class);

    expect(fn () => app(UpdateBlockAction::class)(
        $block,
        UpdateBlockInput::fromValidated(['is_visible' => false]),
        'actor-1',
        $strictLocked,
    ))->toThrow(CapabilityViolationException::class);

    // Leaving is_visible unchanged succeeds cleanly.
    $updatedSection = app(UpdateSectionAction::class)(
        $section,
        UpdateSectionInput::fromValidated(['heading' => 'Updated Hero', 'is_visible' => true]),
        'actor-1',
        $strictLocked,
    );

    expect($updatedSection->heading)->toBe('Updated Hero')
        ->and($updatedSection->is_visible)->toBeTrue();
});

it('round-trips restrictFieldsToDeclared and editableFields through blueprints and rejects unknown field names', function (): void {
    $blueprint = DocumentBlueprint::make('site.marketing')
        ->capabilities(ContentCapabilities::locked(canToggleVisibility: false))
        ->restrictFieldsToDeclared()
        ->section('hero', function (SectionBlueprint $section): void {
            $section->eyebrow('WELCOME')
                ->heading('Build Capability')
                ->editableFields(['eyebrow', 'heading', 'subheading'])
                ->article('intro', function (ArticleBlueprint $article): void {
                    $article->editableFields(['heading'])
                        ->text('headline', ['content' => 'Intro text'], editableFields: ['title', 'content'])
                        ->cta('primary', ['label' => 'Go', 'url' => '/courses'], editableFields: ['label', 'url'])
                        ->image('cover', ['alt_text' => 'Cover'], editableFields: ['media_ref', 'alt_text'])
                        ->list('pillars', ['title' => 'Pillars', 'items' => [['label' => 'Fast']]], editableFields: ['title', 'items.label']);
                });
        });

    $array = $blueprint->toArray();
    $rehydrated = DocumentBlueprint::fromArray($array);

    expect($rehydrated->restrictsFieldsToDeclared())->toBeTrue()
        ->and($rehydrated->getCapabilities()->canToggleVisibility)->toBeFalse()
        ->and($rehydrated->findSection('hero')?->getEditableFields())->toBe(['eyebrow', 'heading', 'subheading'])
        ->and($rehydrated->findSection('hero')?->findArticle('intro')?->getEditableFields())->toBe(['heading'])
        ->and($rehydrated->findSection('hero')?->findArticle('intro')?->findBlock('headline')?->editableFields)->toBe(['title', 'content'])
        ->and($rehydrated->findSection('hero')?->findArticle('intro')?->findBlock('primary')?->editableFields)->toBe(['label', 'url'])
        ->and($rehydrated->findSection('hero')?->findArticle('intro')?->findBlock('cover')?->editableFields)->toBe(['media_ref', 'alt_text'])
        ->and($rehydrated->findSection('hero')?->findArticle('intro')?->findBlock('pillars')?->editableFields)->toBe(['title', 'items.label']);

    expect(fn () => DocumentBlueprint::make('site.bad_section_field')
        ->section('hero', function (SectionBlueprint $section): void {
            $section->editableFields(['not_a_field']);
        }))
        ->toThrow(InvalidBlueprintException::class);

    expect(fn () => DocumentBlueprint::make('site.bad_block_field')
        ->section('hero', function (SectionBlueprint $section): void {
            $section->article('intro', function (ArticleBlueprint $article): void {
                $article->text('body', ['content' => 'x'], editableFields: ['unknown_prop']);
            });
        }))
        ->toThrow(InvalidBlueprintException::class);
});

it('resolves editable field policy precedence across config overrides, explicit editableFields, restrictFieldsToDeclared, and unrestricted blueprints', function (): void {
    $restricted = DocumentBlueprint::make('site.home')
        ->capabilities(ContentCapabilities::locked(canToggleVisibility: false))
        ->restrictFieldsToDeclared()
        ->section('hero', function (SectionBlueprint $section): void {
            $section->eyebrow('EYEBROW')
                ->heading('Heading')
                ->article('intro', function (ArticleBlueprint $article): void {
                    $article->layout('split')
                        ->text('headline', ['content' => 'Copy', 'format' => TextFormat::Plain->value])
                        ->text('titled_copy', ['title' => 'Heading', 'content' => 'Copy'])
                        ->cta('primary', ['label' => 'Explore', 'url' => '/courses', 'target' => CtaTarget::Self->value, 'variant' => 'primary'])
                        ->image('banner', ['media_preset' => 'image', 'alt_text' => 'Banner'])
                        ->list('advantages', [
                            'title' => 'Core Advantages',
                            'variant' => 'cards',
                            'items' => [
                                ['label' => 'One', 'body' => 'Detail'],
                            ],
                        ])
                        ->block('timeline', 'roadmap', ['title' => 'Schedule']);
                });
        })
        ->section('footer', function (SectionBlueprint $section): void {
            $section->article('main', function (ArticleBlueprint $article): void {
                $article->text('legal', ['content' => 'All rights reserved.']);
            });
        })
        ->section('cards', function (SectionBlueprint $section): void {
            $section->heading('Cards')
                ->repeatableArticle(function (ArticleBlueprint $article): void {
                    $article->heading('Card')
                        ->text('summary', ['content' => 'Summary']);
                });
        });

    $freeform = DocumentBlueprint::make('site.freeform')
        ->capabilities(ContentCapabilities::freeform())
        ->section('body', function (SectionBlueprint $section): void {
            $section->heading('Body')->article('main', function (ArticleBlueprint $article): void {
                $article->text('text', ['content' => 'Hi']);
            });
        });

    $registry = app(BlueprintRegistry::class);
    $registry->register($restricted);
    $registry->register($freeform);

    $resolver = app(BlueprintFieldPolicyResolver::class);

    // 1. Declared-field derivation when restrictFieldsToDeclared() is active:
    expect($resolver->sectionEditableFields('site.home', 'hero'))->toBe(['eyebrow', 'heading'])
        ->and($resolver->sectionEditableFields('site.home', 'footer'))->toBe([])
        ->and($resolver->articleEditableFields('site.home', 'hero', 'intro'))->toBe([])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'headline'))->toBe(['content'])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'titled_copy'))->toBe(['title', 'content'])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'primary'))->toBe(['label', 'url'])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'banner'))->toBe(['media_ref', 'alt_text', 'focal_x', 'focal_y'])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'advantages'))->toBe(['title', 'items.label', 'items.body'])
        ->and($resolver->listItemEditableFields('site.home', 'hero', 'intro', 'advantages'))->toBe(['label', 'body'])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'roadmap'))->toBeNull()
        ->and($resolver->articleEditableFields('site.home', 'cards', null))->toBe(['heading'])
        ->and($resolver->blockEditableFields('site.home', 'cards', null, 'summary'))->toBe(['content']);

    // 2. Unrestricted blueprint returns null (all fields editable):
    expect($resolver->sectionEditableFields('site.freeform', 'body'))->toBeNull()
        ->and($resolver->articleEditableFields('site.freeform', 'body', 'main'))->toBeNull()
        ->and($resolver->blockEditableFields('site.freeform', 'body', 'main', 'text'))->toBeNull();

    // 3. Project config override takes precedence (including explicit null to unlock):
    config()->set('content.blueprints.editable_fields', [
        'site.home.hero' => ['eyebrow', 'heading', 'subheading'],
        'site.home.hero.intro.headline' => ['title', 'format', 'content'],
        'site.home.hero.intro.primary' => null,
    ]);

    expect($resolver->sectionEditableFields('site.home', 'hero'))->toBe(['eyebrow', 'heading', 'subheading'])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'headline'))->toBe(['title', 'format', 'content'])
        ->and($resolver->blockEditableFields('site.home', 'hero', 'intro', 'primary'))->toBeNull();
});

it('rejects mutations to disallowed fields on restricted blueprints while permitting unchanged echoed values and allowed edits', function (): void {
    bindAllowAllForEditableFieldsTests();

    $caps = ContentCapabilities::locked(canToggleVisibility: false);
    $blueprint = DocumentBlueprint::make('site.enforced')
        ->capabilities($caps)
        ->restrictFieldsToDeclared()
        ->section('hero', function (SectionBlueprint $section): void {
            $section->eyebrow('EYEBROW')
                ->heading('Heading')
                ->article('intro', function (ArticleBlueprint $article): void {
                    $article->heading('Subhead')
                        ->text('headline', ['content' => 'Copy', 'format' => TextFormat::Plain->value])
                        ->cta('primary', ['label' => 'Go', 'url' => '/courses', 'variant' => 'primary'])
                        ->image('cover', ['media_preset' => 'image', 'alt_text' => 'Cover'])
                        ->list('items_list', ['title' => 'Items', 'items' => [['label' => 'A', 'body' => 'B']]]);
                });
        });

    app(BlueprintRegistry::class)->register($blueprint);

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'cms_page',
        'documentable_id' => 'page-enforced',
        'blueprint_key' => 'site.enforced',
    ]), 'actor-1');

    app(SyncDocumentBlueprintAction::class)($document, SyncDocumentBlueprintInput::fromValidated([
        'blueprint_key' => 'site.enforced',
    ]), 'actor-1');

    $section = Section::query()->where('document_id', $document->id)->firstOrFail();
    $article = Article::query()->where('section_id', $section->id)->firstOrFail();
    $headline = Block::query()->where('article_id', $article->id)->where('key', 'headline')->firstOrFail();
    $cta = Block::query()->where('article_id', $article->id)->where('key', 'primary')->firstOrFail();
    $cover = Block::query()->where('article_id', $article->id)->where('key', 'cover')->firstOrFail();
    $list = Block::query()->where('article_id', $article->id)->where('key', 'items_list')->firstOrFail();
    $listBlock = ListBlock::query()->where('block_id', $list->id)->firstOrFail();
    $listItem = ListItem::query()->where('list_block_id', $listBlock->id)->firstOrFail();

    expect(fn () => app(UpdateSectionAction::class)(
        $section,
        UpdateSectionInput::fromValidated(['subheading' => 'Disallowed subheading']),
        'actor-1',
        $caps,
    ))->toThrow(CapabilityViolationException::class);

    expect(fn () => app(UpdateArticleAction::class)(
        $article,
        UpdateArticleInput::fromValidated(['icon' => 'star']),
        'actor-1',
        $caps,
    ))->toThrow(CapabilityViolationException::class);

    expect(fn () => app(UpdateBlockAction::class)(
        $headline,
        UpdateBlockInput::fromValidated(['payload' => ['format' => 'markdown', 'content' => 'Copy']]),
        'actor-1',
        $caps,
    ))->toThrow(CapabilityViolationException::class);

    expect(fn () => app(UpdateBlockAction::class)(
        $cta,
        UpdateBlockInput::fromValidated(['payload' => ['label' => 'Go', 'url' => '/courses', 'variant' => 'secondary']]),
        'actor-1',
        $caps,
    ))->toThrow(CapabilityViolationException::class);

    expect(fn () => app(UpdateBlockAction::class)(
        $cover,
        UpdateBlockInput::fromValidated(['payload' => ['alt_text' => 'Cover', 'frame' => 'rounded']]),
        'actor-1',
        $caps,
    ))->toThrow(CapabilityViolationException::class);

    expect(fn () => app(UpdateListItemAction::class)(
        $listItem,
        UpdateListItemInput::fromValidated(['url' => '/evil']),
        'actor-1',
        $caps,
    ))->toThrow(CapabilityViolationException::class);

    // Echoing unchanged disallowed fields while updating allowed fields succeeds cleanly.
    $updatedSection = app(UpdateSectionAction::class)(
        $section,
        UpdateSectionInput::fromValidated(['eyebrow' => 'NEW EYEBROW', 'heading' => 'New Heading', 'subheading' => null, 'icon' => null]),
        'actor-1',
        $caps,
    );
    $updatedHeadline = app(UpdateBlockAction::class)(
        $headline,
        UpdateBlockInput::fromValidated(['payload' => ['format' => 'plain', 'content' => 'Updated Copy']]),
        'actor-1',
        $caps,
    );
    $updatedItem = app(UpdateListItemAction::class)(
        $listItem,
        UpdateListItemInput::fromValidated(['label' => 'Updated A', 'body' => 'Updated B', 'url' => null, 'icon' => null]),
        'actor-1',
        $caps,
    );

    expect($updatedSection->eyebrow)->toBe('NEW EYEBROW')
        ->and($updatedHeadline->textBlock?->content)->toBe('Updated Copy')
        ->and($updatedItem->label)->toBe('Updated A');
});
