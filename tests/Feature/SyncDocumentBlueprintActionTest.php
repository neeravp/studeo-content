<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Studeo\Content\Actions\CreateArticleAction;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\SyncDocumentBlueprintAction;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Actions\UpdateSectionAction;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\BlueprintSyncResultData;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\SyncDocumentBlueprintInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Data\UpdateSectionInput;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Events\DocumentBlueprintSynced;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Models\Section;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Queries\GetPublishedDocumentViewQuery;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Services\DocumentViewCache;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Support\DenyAllContentAuthorizer;

function allowAllCycle6SyncAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

it('enforces DocumentSyncBlueprint authorization and resolves registered or explicit blueprints', function (): void {
    allowAllCycle6SyncAbilities();

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'auth-sync',
        'state' => DocumentState::Published,
    ]), 'actor-1');

    app()->bind(ContentAuthorizer::class, DenyAllContentAuthorizer::class);

    expect(static fn (): BlueprintSyncResultData => app(SyncDocumentBlueprintAction::class)(
        $document,
        SyncDocumentBlueprintInput::fromValidated(['blueprint_key' => 'missing.key']),
        'actor-1',
    ))->toThrow(AuthorizationException::class);

    $authorizerFake = new class implements ContentAuthorizer
    {
        public ?ContentAbility $ability = null;

        public function allows(ContentAuthorizationContext $context): bool
        {
            $this->ability = $context->ability;

            return $context->ability === ContentAbility::DocumentSyncBlueprint;
        }
    };
    app()->instance(ContentAuthorizer::class, $authorizerFake);

    expect(static fn (): BlueprintSyncResultData => app(SyncDocumentBlueprintAction::class)(
        $document,
        SyncDocumentBlueprintInput::fromValidated(['blueprint_key' => 'unregistered.bp']),
        'actor-1',
    ))->toThrow(ContentNotFoundException::class)
        ->and($authorizerFake->ability)->toBe(ContentAbility::DocumentSyncBlueprint);
});

it('syncs idempotently, preserves editor edits, suppresses no-op side effects, invalidates cache, and reports orphans without deletion', function (): void {
    allowAllCycle6SyncAbilities();

    $v1 = DocumentBlueprint::make('landing.v1')
        ->section('hero', static function (SectionBlueprint $section): void {
            $section
                ->heading('Initial Heading')
                ->variant('light')
                ->article('intro', static function (ArticleBlueprint $article): void {
                    $article
                        ->layout('split')
                        ->text('headline', ['title' => 'Hero', 'content' => 'Default copy', 'format' => TextFormat::Plain->value], 'main')
                        ->list('bullets', [
                            'title' => 'Features',
                            'variant' => 'bullet',
                            'items' => [
                                [
                                    'label' => 'Fast',
                                    'children' => [['label' => 'Sub-millisecond']],
                                ],
                            ],
                        ], 'main')
                        ->image('banner', ['media_ref' => null, 'alt_text' => 'Placeholder'], 'media')
                        ->cta('cta_main', ['label' => 'Contact', 'url' => '/contact'], 'actions');
                });
        })
        ->section('cards', static function (SectionBlueprint $section): void {
            $section->repeatableArticle(static function (ArticleBlueprint $article): void {
                $article->layout('card')->text('body', ['content' => 'Starter card']);
            }, min: 2, max: 4);
        });

    app(BlueprintRegistry::class)->register($v1);

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'sync-home',
        'state' => DocumentState::Published,
    ]), 'actor-1');

    // Warm published cache before sync.
    $beforeSyncView = app(GetPublishedDocumentViewQuery::class)('page', 'sync-home');
    expect($beforeSyncView?->sections())->toBe([]);

    Event::fake([DocumentBlueprintSynced::class]);

    $first = app(SyncDocumentBlueprintAction::class)(
        $document,
        SyncDocumentBlueprintInput::fromValidated(['blueprint_key' => 'landing.v1']),
        'actor-1',
    );

    expect($first->changed)->toBeTrue()
        ->and($first->createdSections)->toBe(2)
        ->and($first->createdArticles)->toBe(3)
        ->and($first->createdBlocks)->toBe(6);

    Event::assertDispatched(DocumentBlueprintSynced::class, static fn (DocumentBlueprintSynced $event): bool => $event->blueprintKey === 'landing.v1'
        && $event->createdSections === 2
        && $event->createdArticles === 3
        && $event->createdBlocks === 6
        && $event->version === 2);

    $cache = app(DocumentViewCache::class);
    expect($cache->get('page', 'sync-home', DocumentState::Published, false))->toBeNull();

    $afterFirstView = app(GetPublishedDocumentViewQuery::class)('page', 'sync-home');
    expect($afterFirstView?->document()->blueprintKey)->toBe('landing.v1')
        ->and($afterFirstView?->block('hero.intro.banner')?->image()?->mediaRef)->toBeNull()
        ->and($afterFirstView?->block('hero.intro.bullets')?->list()?->items[0]->children[0]->label)->toBe('Sub-millisecond')
        ->and($afterFirstView?->section('cards')?->articles)->toHaveCount(2);

    // Editor modifies heading and text block copy, and adds a keyed article inside repeatable 'cards'.
    $heroSection = Section::query()->where('document_id', $document->id)->where('key', 'hero')->firstOrFail();
    $cardsSection = Section::query()->where('document_id', $document->id)->where('key', 'cards')->firstOrFail();
    $headlineBlock = Block::query()->where('key', 'headline')->firstOrFail();
    app(UpdateSectionAction::class)($heroSection, UpdateSectionInput::fromValidated(['heading' => 'Editor Heading']), 'editor-1', ContentCapabilities::freeform());
    app(UpdateBlockAction::class)($headlineBlock, UpdateBlockInput::fromValidated([
        'payload' => ['content' => 'Editor modified copy', 'format' => TextFormat::Plain->value],
    ]), 'editor-1', ContentCapabilities::freeform());
    app(CreateArticleAction::class)($cardsSection, CreateArticleInput::fromValidated(['key' => 'featured_card']), 'editor-1', ContentCapabilities::freeform());

    // Re-warm cache and verify idempotent no-op re-sync makes zero mutations and fires zero events.
    $warmView = app(GetPublishedDocumentViewQuery::class)('page', 'sync-home');
    $versionBeforeNoOp = $document->fresh()?->version;
    Event::fake([DocumentBlueprintSynced::class]);

    $noop = app(SyncDocumentBlueprintAction::class)(
        $document->fresh() ?? $document,
        SyncDocumentBlueprintInput::fromValidated([]),
        'actor-1',
    );

    expect($noop->changed)->toBeFalse()
        ->and($noop->createdSections)->toBe(0)
        ->and($noop->createdArticles)->toBe(0)
        ->and($noop->createdBlocks)->toBe(0)
        ->and($noop->orphanedArticles)->toBe([])
        ->and($document->fresh()?->version)->toBe($versionBeforeNoOp)
        ->and($cache->get('page', 'sync-home', DocumentState::Published, false))->not->toBeNull()
        ->and(TextBlock::query()->where('block_id', $headlineBlock->id)->value('content'))->toBe('Editor modified copy')
        ->and($heroSection->fresh()?->heading)->toBe('Editor Heading');

    Event::assertNotDispatched(DocumentBlueprintSynced::class);

    // Add a keyed article in fixed 'hero' before evolving blueprint to v2 so article orphan reporting is covered too.
    app(CreateArticleAction::class)($heroSection, CreateArticleInput::fromValidated(['key' => 'legacy_card']), 'editor-1', ContentCapabilities::freeform());

    // Evolve blueprint to v2: remove 'cta_main' and 'cards' section, add 'footer' section and 'note' block.
    $v2 = DocumentBlueprint::make('landing.v1')
        ->section('hero', static function (SectionBlueprint $section): void {
            $section
                ->heading('Changed Blueprint Heading Should Not Overwrite')
                ->article('intro', static function (ArticleBlueprint $article): void {
                    $article
                        ->text('headline', ['content' => 'Blueprint default ignored'], 'main')
                        ->list('bullets', [], 'main')
                        ->image('banner', [], 'media')
                        ->text('note', ['content' => 'New v2 block'], 'main');
                });
        })
        ->section('footer', static function (SectionBlueprint $section): void {
            $section->article('legal', static function (ArticleBlueprint $article): void {
                $article->text('copyright', ['content' => '2026 Studeo']);
            });
        });

    $evolved = app(SyncDocumentBlueprintAction::class)(
        $document->fresh() ?? $document,
        SyncDocumentBlueprintInput::fromValidated([]),
        'actor-1',
        $v2,
    );

    expect($evolved->changed)->toBeTrue()
        ->and($evolved->createdSections)->toBe(1)
        ->and($evolved->createdArticles)->toBe(1)
        ->and($evolved->createdBlocks)->toBe(2)
        ->and($evolved->orphanedSections)->toBe(['cards'])
        ->and($evolved->orphanedArticles)->toBe(['hero.legacy_card'])
        ->and($evolved->orphanedBlocks)->toBe(['hero.intro.cta_main'])
        ->and(BlueprintSyncResultData::fromArray($evolved->toArray())->toArray())->toBe($evolved->toArray())
        ->and(Section::query()->where('document_id', $document->id)->where('key', 'cards')->exists())->toBeTrue()
        ->and(Article::query()->where('key', 'legacy_card')->exists())->toBeTrue()
        ->and(Block::query()->where('key', 'cta_main')->exists())->toBeTrue()
        ->and(ImageBlock::query()->count())->toBe(1)
        ->and(TextBlock::query()->where('block_id', $headlineBlock->id)->value('content'))->toBe('Editor modified copy')
        ->and($heroSection->fresh()?->heading)->toBe('Editor Heading')
        ->and(Article::query()->where('key', 'legal')->exists())->toBeTrue();
});

it('rejects unknown block types and suppresses events and writes when sync transaction rolls back', function (): void {
    allowAllCycle6SyncAbilities();

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'rollback-sync',
        'state' => DocumentState::Published,
    ]), 'actor-1');

    $unknown = DocumentBlueprint::make('unknown.block')
        ->section('hero', static function (SectionBlueprint $section): void {
            $section->article('intro', static function (ArticleBlueprint $article): void {
                $article->block('unregistered_widget', 'widget');
            });
        });

    expect(static fn (): BlueprintSyncResultData => app(SyncDocumentBlueprintAction::class)(
        $document,
        SyncDocumentBlueprintInput::fromValidated([]),
        'actor-1',
        $unknown,
    ))->toThrow(InvalidBlueprintException::class);

    $valid = DocumentBlueprint::make('rollback.valid')
        ->section('hero', static function (SectionBlueprint $section): void {
            $section->article('intro', static function (ArticleBlueprint $article): void {
                $article->text('headline', ['content' => 'Should roll back']);
            });
        });

    Event::fake([DocumentBlueprintSynced::class]);

    try {
        DB::transaction(static function () use ($document, $valid): void {
            app(SyncDocumentBlueprintAction::class)(
                $document,
                SyncDocumentBlueprintInput::fromValidated([]),
                'actor-1',
                $valid,
            );

            throw new RuntimeException('Simulated transaction abort');
        });
    } catch (RuntimeException) {
    }

    expect(Section::query()->where('document_id', $document->id)->count())->toBe(0);
    Event::assertNotDispatched(DocumentBlueprintSynced::class);
});
