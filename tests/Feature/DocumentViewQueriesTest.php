<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Actions\CreateArticleAction;
use Studeo\Content\Actions\CreateBlockAction;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\CreateListItemAction;
use Studeo\Content\Actions\CreateSectionAction;
use Studeo\Content\Actions\StartDraftAction;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Data\CreateSectionInput;
use Studeo\Content\Data\CtaBlockData;
use Studeo\Content\Data\EmbedBlockData;
use Studeo\Content\Data\ImageBlockData;
use Studeo\Content\Data\ListBlockData;
use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\StartDraftInput;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\Data\TextBlockData;
use Studeo\Content\DocumentView;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Queries\GetDocumentViewByIdQuery;
use Studeo\Content\Queries\GetDraftDocumentViewQuery;
use Studeo\Content\Queries\GetPublishedDocumentViewQuery;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Support\DenyAllContentAuthorizer;

function allowAllCycle5QueryAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

function registerCycle5CustomStatBlock(): void
{
    app(BlockTypeRegistry::class)->register(new class implements BlockTypeDefinition
    {
        public function type(): string
        {
            return 'stat_card';
        }

        public function modelClass(): string
        {
            return TextBlock::class;
        }

        public function defaultPayload(): array
        {
            return ['metric' => '0', 'caption' => null];
        }

        public function validatePayload(array $payload): array
        {
            return [
                'metric' => (string) ($payload['metric'] ?? '0'),
                'caption' => isset($payload['caption']) ? (string) $payload['caption'] : null,
            ];
        }

        public function persist(int $blockId, array $payload): Model
        {
            return TextBlock::query()->updateOrCreate(
                ['block_id' => $blockId],
                [
                    'title' => $payload['caption'],
                    'content' => (string) $payload['metric'],
                    'format' => TextFormat::Plain->value,
                ],
            );
        }

        public function hydrateBatch(array $blockIds): array
        {
            /** @var array<int, TextBlock> $models */
            $models = TextBlock::query()->whereIn('block_id', $blockIds)->get()->keyBy('block_id')->all();

            return $models;
        }

        public function serialize(Model $typedBlock): array
        {
            /** @var TextBlock $typedBlock */
            return [
                'metric' => $typedBlock->content,
                'caption' => $typedBlock->title,
            ];
        }

        public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
        {
            return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
        }
    });
}

it('returns null on GetPublishedDocumentViewQuery when only a draft exists', function (): void {
    allowAllCycle5QueryAbilities();

    app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'draft-only',
    ]), 'editor-1');

    $published = app(GetPublishedDocumentViewQuery::class)('page', 'draft-only');

    expect($published)->toBeNull();
});

it('hydrates published DocumentView with bounded queries, typed blocks, nested list items, batch media, safe text, embeds, and custom blocks', function (): void {
    allowAllCycle5QueryAbilities();
    config()->set('content.embeds.enabled', true);

    $mediaFake = new class implements ContentMediaResolver
    {
        public int $calls = 0;

        /** @var list<array{media_ref: string, preset?: string|null}> */
        public array $capturedRefs = [];

        public function resolve(string $mediaRef, ?string $preset = null): ?ResolvedMediaData
        {
            return null;
        }

        public function resolveMany(array $references): array
        {
            $this->calls++;
            $this->capturedRefs = $references;

            return [
                'media/hero-banner' => new ResolvedMediaData(
                    mediaRef: 'media/hero-banner',
                    preset: 'hero',
                    url: 'https://cdn.example.com/hero-1200.webp',
                    srcset: 'https://cdn.example.com/hero-600.webp 600w, https://cdn.example.com/hero-1200.webp 1200w',
                    width: 1200,
                    height: 800,
                    mimeType: 'image/webp',
                ),
            ];
        }

        public function store(string|SplFileInfo $source, ?string $preset = null): StoredMediaData
        {
            return new StoredMediaData('media/hero-banner', $preset, 'https://cdn.example.com/hero-1200.webp');
        }

        public function delete(string $mediaRef, ?string $preset = null): void {}

        public function requirements(?string $preset = null): ?MediaRequirementsData
        {
            return null;
        }
    };
    app()->instance(ContentMediaResolver::class, $mediaFake);

    app()->bind(EmbedResolver::class, static fn (): EmbedResolver => new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            return $params;
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return ['provider' => $provider, 'reference' => $reference, 'widget_html_safe_data' => ['zoom' => $params['zoom'] ?? 10]];
        }
    });

    app()->forgetInstance(BlockTypeRegistry::class);
    registerCycle5CustomStatBlock();

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'rich-home',
        'state' => DocumentState::Published,
        'blueprint_key' => 'home',
    ]), 'actor-1');

    $visibleSection = app(CreateSectionAction::class)($document, CreateSectionInput::fromValidated([
        'key' => 'hero',
        'heading' => 'Hero Section',
        'is_visible' => true,
    ]), 'actor-1');

    $hiddenSection = app(CreateSectionAction::class)($document, CreateSectionInput::fromValidated([
        'key' => 'secret_band',
        'heading' => 'Hidden Band',
        'is_visible' => false,
    ]), 'actor-1');

    $hiddenSectionArticle = app(CreateArticleAction::class)($hiddenSection, CreateArticleInput::fromValidated([
        'key' => 'inside_hidden',
        'is_visible' => true,
    ]), 'actor-1');

    app(CreateBlockAction::class)($hiddenSectionArticle, CreateBlockInput::fromValidated([
        'type' => 'text',
        'key' => 'secret_text',
        'is_visible' => true,
        'payload' => ['content' => 'Never leaked publicly', 'format' => TextFormat::Plain->value],
    ]), 'actor-1');

    $visibleArticle = app(CreateArticleAction::class)($visibleSection, CreateArticleInput::fromValidated([
        'key' => 'intro',
        'layout' => 'split',
        'is_visible' => true,
    ]), 'actor-1');

    $hiddenArticle = app(CreateArticleAction::class)($visibleSection, CreateArticleInput::fromValidated([
        'key' => 'draft_card',
        'is_visible' => false,
    ]), 'actor-1');

    app(CreateBlockAction::class)($hiddenArticle, CreateBlockInput::fromValidated([
        'type' => 'text',
        'key' => 'hidden_article_block',
        'is_visible' => true,
        'payload' => ['content' => 'Hidden article descendant', 'format' => TextFormat::Plain->value],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'text',
        'slot' => 'main',
        'key' => 'headline',
        'payload' => ['title' => 'Welcome', 'content' => '<p>Safe <strong>copy</strong></p><script>alert(1)</script>', 'format' => TextFormat::Html->value],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'text',
        'slot' => 'main',
        'key' => 'plain_note',
        'payload' => ['content' => '<script>raw</script>', 'format' => TextFormat::Plain->value],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'text',
        'slot' => 'main',
        'key' => 'md_note',
        'payload' => ['content' => '**Markdown** copy', 'format' => TextFormat::Markdown->value],
    ]), 'actor-1');

    $listBlock = app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'list',
        'slot' => 'main',
        'key' => 'features',
        'payload' => ['title' => 'Features', 'variant' => 'bullet'],
    ]), 'actor-1');

    $listModel = $listBlock->listBlock()->firstOrFail();
    $rootItem = app(CreateListItemAction::class)($listModel, CreateListItemInput::fromValidated(['label' => 'Root A']), 'actor-1');
    $childItem = app(CreateListItemAction::class)($listModel, CreateListItemInput::fromValidated(['parent_id' => $rootItem->id, 'label' => 'Child A1']), 'actor-1');
    app(CreateListItemAction::class)($listModel, CreateListItemInput::fromValidated(['parent_id' => $childItem->id, 'label' => 'Grandchild A1a']), 'actor-1');
    app(CreateListItemAction::class)($listModel, CreateListItemInput::fromValidated(['label' => 'Root B']), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'image',
        'slot' => 'media',
        'key' => 'hero_photo',
        'payload' => [
            'media_ref' => 'media/hero-banner',
            'media_preset' => 'hero',
            'alt_text' => 'Studio banner',
            'focal_x' => 42.5,
            'focal_y' => 60.0,
            'lightbox' => true,
        ],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'image',
        'slot' => 'media',
        'key' => 'empty_slot',
        'payload' => ['media_ref' => null, 'alt_text' => 'Placeholder'],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'cta',
        'slot' => 'actions',
        'key' => 'book',
        'payload' => ['label' => 'Book Call', 'url' => 'https://example.com/book', 'target' => CtaTarget::Blank->value],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'embed',
        'slot' => 'aside',
        'key' => 'map',
        'payload' => ['provider' => 'mapbox', 'reference' => 'hq', 'params' => ['zoom' => 14]],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'stat_card',
        'slot' => 'aside',
        'key' => 'uptime',
        'payload' => ['metric' => '99.99%', 'caption' => 'SLA'],
    ]), 'actor-1');

    app(CreateBlockAction::class)($visibleArticle, CreateBlockInput::fromValidated([
        'type' => 'text',
        'slot' => 'main',
        'key' => 'hidden_copy',
        'is_visible' => false,
        'payload' => ['content' => 'Hidden block text', 'format' => TextFormat::Plain->value],
    ]), 'actor-1');

    // Measure bounded query count on a cache-bypassed read.
    config()->set('content.cache.enabled', false);
    DB::enableQueryLog();
    DB::flushQueryLog();

    $view = app(GetPublishedDocumentViewQuery::class)('page', 'rich-home');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($view)->toBeInstanceOf(DocumentView::class)
        ->and(count($queries))->toBeLessThanOrEqual(11)
        ->and($mediaFake->calls)->toBe(1)
        ->and($mediaFake->capturedRefs)->toBe([['media_ref' => 'media/hero-banner', 'preset' => 'hero']]);

    assert($view instanceof DocumentView);

    expect($view->sections())->toHaveCount(1)
        ->and($view->has('secret_band'))->toBeFalse()
        ->and($view->has('secret_band.inside_hidden'))->toBeFalse()
        ->and($view->has('secret_band.inside_hidden.secret_text'))->toBeFalse()
        ->and($view->has('hero.draft_card'))->toBeFalse()
        ->and($view->has('hero.draft_card.hidden_article_block'))->toBeFalse()
        ->and($view->has('hero.intro.hidden_copy'))->toBeFalse()
        ->and($view->blocksInSlot('hero.intro', 'main'))->toHaveCount(4);

    $textPayload = $view->block('hero.intro.headline')?->text();
    $plainPayload = $view->block('hero.intro.plain_note')?->text();
    $markdownPayload = $view->block('hero.intro.md_note')?->text();
    expect($textPayload)->toBeInstanceOf(TextBlockData::class)
        ->and($textPayload?->renderedHtml)->toContain('<p>Safe <strong>copy</strong></p>')
        ->and($textPayload?->renderedHtml)->not->toContain('<script>')
        ->and($plainPayload?->renderedHtml)->toBe('&lt;script&gt;raw&lt;/script&gt;')
        ->and($markdownPayload?->renderedHtml)->toContain('<strong>Markdown</strong> copy');

    $listPayload = $view->block('hero.intro.features')?->list();
    expect($listPayload)->toBeInstanceOf(ListBlockData::class)
        ->and($listPayload?->items)->toHaveCount(2)
        ->and($listPayload?->items[0]->label)->toBe('Root A')
        ->and($listPayload?->items[0]->children[0]->label)->toBe('Child A1')
        ->and($listPayload?->items[0]->children[0]->children[0]->label)->toBe('Grandchild A1a')
        ->and($listPayload?->items[1]->label)->toBe('Root B');

    $heroImagePayload = $view->block('hero.intro.hero_photo')?->image();
    expect($heroImagePayload)->toBeInstanceOf(ImageBlockData::class)
        ->and($heroImagePayload?->focalX)->toBe(42.5)
        ->and($heroImagePayload?->media?->url)->toBe('https://cdn.example.com/hero-1200.webp');

    $emptyImagePayload = $view->block('hero.intro.empty_slot')?->image();
    expect($emptyImagePayload)->toBeInstanceOf(ImageBlockData::class)
        ->and($emptyImagePayload?->media)->toBeNull();

    $ctaPayload = $view->block('hero.intro.book')?->cta();
    expect($ctaPayload)->toBeInstanceOf(CtaBlockData::class)
        ->and($ctaPayload?->target)->toBe(CtaTarget::Blank);

    $embedPayload = $view->block('hero.intro.map')?->embed();
    expect($embedPayload)->toBeInstanceOf(EmbedBlockData::class)
        ->and($embedPayload?->resolved)->toBe(['provider' => 'mapbox', 'reference' => 'hq', 'widget_html_safe_data' => ['zoom' => 14]]);

    $customBlock = $view->block('hero.intro.uptime');
    expect($customBlock?->payload)->toBe(['metric' => '99.99%', 'caption' => 'SLA']);

    // Explicit includeHidden = true returns hidden containers & blocks in both lists and lookup maps.
    $fullView = app(GetPublishedDocumentViewQuery::class)('page', 'rich-home', includeHidden: true);
    expect($fullView)->toBeInstanceOf(DocumentView::class)
        ->and($fullView?->sections())->toHaveCount(2)
        ->and($fullView?->visibleSections())->toHaveCount(1)
        ->and($fullView?->has('secret_band.inside_hidden.secret_text'))->toBeTrue()
        ->and($fullView?->has('hero.draft_card.hidden_article_block'))->toBeTrue()
        ->and($fullView?->has('hero.intro.hidden_copy'))->toBeTrue()
        ->and($fullView?->blocksInSlot('hero.intro', 'main'))->toHaveCount(5);
});

it('enforces DocumentViewDraft authorization on GetDraftDocumentViewQuery and defaults includeHidden to true', function (): void {
    allowAllCycle5QueryAbilities();

    $draft = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'article',
        'documentable_id' => '42',
    ]), 'editor-1');

    $section = app(CreateSectionAction::class)($draft, CreateSectionInput::fromValidated([
        'key' => 'notes',
        'is_visible' => false,
    ]), 'editor-1');
    $article = app(CreateArticleAction::class)($section, CreateArticleInput::fromValidated([
        'key' => 'body',
        'is_visible' => true,
    ]), 'editor-1');
    app(CreateBlockAction::class)($article, CreateBlockInput::fromValidated([
        'type' => 'text',
        'key' => 'copy',
        'payload' => ['content' => 'Draft only', 'format' => TextFormat::Plain->value],
    ]), 'editor-1');

    // Default fail-closed authorizer denies draft reads.
    app()->bind(ContentAuthorizer::class, DenyAllContentAuthorizer::class);
    expect(static fn (): ?DocumentView => app(GetDraftDocumentViewQuery::class)('article', '42', 'stranger'))
        ->toThrow(AuthorizationException::class);

    // Custom authorizer inspecting exact ability and subject allows draft read.
    $authorizerFake = new class implements ContentAuthorizer
    {
        /** @var list<ContentAuthorizationContext> */
        public array $contexts = [];

        public function allows(ContentAuthorizationContext $context): bool
        {
            $this->contexts[] = $context;

            return $context->ability === ContentAbility::DocumentViewDraft && $context->actorId === 'reviewer-1';
        }
    };
    app()->instance(ContentAuthorizer::class, $authorizerFake);

    $draftView = app(GetDraftDocumentViewQuery::class)('article', '42', 'reviewer-1');
    $filteredDraftView = app(GetDraftDocumentViewQuery::class)('article', '42', 'reviewer-1', includeHidden: false);
    $missingDraft = app(GetDraftDocumentViewQuery::class)('article', '999', 'reviewer-1');

    expect($authorizerFake->contexts)->toHaveCount(3)
        ->and($authorizerFake->contexts[0]->ability)->toBe(ContentAbility::DocumentViewDraft)
        ->and($authorizerFake->contexts[0]->subject)->toBe(['documentable_type' => 'article', 'documentable_id' => '42'])
        ->and($draftView?->has('notes.body.copy'))->toBeTrue()
        ->and($filteredDraftView?->has('notes'))->toBeFalse()
        ->and($missingDraft)->toBeNull();
});

it('serves published views publicly on GetDocumentViewByIdQuery while guarding draft IDs with DocumentViewDraft', function (): void {
    allowAllCycle5QueryAbilities();

    $published = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'landing',
        'documentable_id' => 'pub-1',
        'state' => DocumentState::Published,
    ]), 'author-1');
    $pubSection = app(CreateSectionAction::class)($published, CreateSectionInput::fromValidated(['key' => 'hero', 'is_visible' => false]), 'author-1');
    app(CreateArticleAction::class)($pubSection, CreateArticleInput::fromValidated(['key' => 'card']), 'author-1');

    $draft = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'landing',
        'documentable_id' => 'draft-1',
        'state' => DocumentState::Draft,
    ]), 'author-1');
    $draftSection = app(CreateSectionAction::class)($draft, CreateSectionInput::fromValidated(['key' => 'preview', 'is_visible' => false]), 'author-1');
    app(CreateArticleAction::class)($draftSection, CreateArticleInput::fromValidated(['key' => 'card']), 'author-1');

    // Revert to default DenyAllContentAuthorizer: published by ID must still succeed publicly, while draft by ID must fail closed!
    app()->bind(ContentAuthorizer::class, DenyAllContentAuthorizer::class);

    $query = app(GetDocumentViewByIdQuery::class);

    expect($query(999999))->toBeNull()
        ->and($query($published->id)?->document()->id)->toBe($published->id)
        ->and($query($published->id)?->has('hero'))->toBeFalse()
        ->and($query($published->id, includeHidden: true)?->has('hero.card'))->toBeTrue()
        ->and(static fn (): ?DocumentView => $query($draft->id))->toThrow(AuthorizationException::class)
        ->and(static fn (): ?DocumentView => $query($draft->id, 'unauthorized-user'))->toThrow(AuthorizationException::class);

    // Authorize DocumentViewDraft receiving the Document model as subject.
    $byIdAuthorizerFake = new class implements ContentAuthorizer
    {
        public ?ContentAuthorizationContext $captured = null;

        public function allows(ContentAuthorizationContext $context): bool
        {
            $this->captured = $context;

            return $context->ability === ContentAbility::DocumentViewDraft && $context->subject instanceof Document;
        }
    };
    app()->instance(ContentAuthorizer::class, $byIdAuthorizerFake);

    $draftView = app(GetDocumentViewByIdQuery::class)($draft->id, 'editor-2');

    expect($byIdAuthorizerFake->captured?->ability)->toBe(ContentAbility::DocumentViewDraft)
        ->and($byIdAuthorizerFake->captured?->actorId)->toBe('editor-2')
        ->and($byIdAuthorizerFake->captured?->subject)->toBeInstanceOf(Document::class)
        ->and($draftView?->has('preview.card'))->toBeTrue();
});
