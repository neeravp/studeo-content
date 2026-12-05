<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Studeo\Content\Actions\CreateArticleAction;
use Studeo\Content\Actions\CreateBlockAction;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\CreateListItemAction;
use Studeo\Content\Actions\CreateSectionAction;
use Studeo\Content\Actions\DeleteBlockAction;
use Studeo\Content\Actions\DeleteDocumentAction;
use Studeo\Content\Actions\DiscardDraftAction;
use Studeo\Content\Actions\PromoteDraftAction;
use Studeo\Content\Actions\ReorderSectionsAction;
use Studeo\Content\Actions\StartDraftAction;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Actions\UpdateSectionAction;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Data\CreateSectionInput;
use Studeo\Content\Data\DiscardDraftInput;
use Studeo\Content\Data\PromoteDraftInput;
use Studeo\Content\Data\ReorderSectionsInput;
use Studeo\Content\Data\StartDraftInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Data\UpdateSectionInput;
use Studeo\Content\DocumentView;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Events\DocumentPublished;
use Studeo\Content\Events\DraftDiscarded;
use Studeo\Content\Events\DraftStarted;
use Studeo\Content\Events\SectionUpdated;
use Studeo\Content\Models\Document;
use Studeo\Content\Queries\GetDraftDocumentViewQuery;
use Studeo\Content\Queries\GetPublishedDocumentViewQuery;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\DocumentViewCache;

function allowAllCycle5CacheAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

it('builds collision-free tag-free deterministic keys across states, visibility modes, and custom stores', function (): void {
    config()->set('content.cache.store', 'array');
    config()->set('content.cache.prefix', 'custom_content:');

    $cache = app(DocumentViewCache::class);

    $keyA = $cache->key('a:b', 'c', DocumentState::Published, includeHidden: false);
    $keyB = $cache->key('a', 'b:c', DocumentState::Published, includeHidden: false);
    $keyDraft = $cache->key('a:b', 'c', DocumentState::Draft, includeHidden: false);
    $keyAll = $cache->key('a:b', 'c', DocumentState::Published, includeHidden: true);

    expect($keyA)->toStartWith('custom_content:doc:')
        ->toEndWith(':published:visible')
        ->and($keyA)->not->toBe($keyB)
        ->and($keyDraft)->toEndWith(':draft:visible')
        ->and($keyAll)->toEndWith(':published:all');
});

it('serves cached plain array snapshots with zero DB queries while executing EmbedResolver dynamically outside cache', function (): void {
    allowAllCycle5CacheAbilities();
    config()->set('content.cache.enabled', true);
    config()->set('content.cache.store', 'array');
    config()->set('content.embeds.enabled', true);

    $embedFake = new class implements EmbedResolver
    {
        public int $calls = 0;

        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            return $params;
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            $this->calls++;

            return ['csrf_token' => 'token-'.$this->calls, 'provider' => $provider];
        }
    };
    app()->instance(EmbedResolver::class, $embedFake);
    app()->forgetInstance(BlockTypeRegistry::class);

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'cached-page',
        'state' => DocumentState::Published,
    ]), 'actor-1');
    $section = app(CreateSectionAction::class)($document, CreateSectionInput::fromValidated(['key' => 'hero']), 'actor-1');
    $article = app(CreateArticleAction::class)($section, CreateArticleInput::fromValidated(['key' => 'main']), 'actor-1');
    app(CreateBlockAction::class)($article, CreateBlockInput::fromValidated([
        'type' => 'embed',
        'key' => 'form',
        'payload' => ['provider' => 'contact_form', 'reference' => 'sales', 'params' => ['theme' => 'light']],
    ]), 'actor-1');

    // First read populates cache and resolves embed token-1.
    $firstView = app(GetPublishedDocumentViewQuery::class)('page', 'cached-page');
    $cache = app(DocumentViewCache::class);
    $cacheKey = $cache->key('page', 'cached-page', DocumentState::Published, includeHidden: false);
    $rawCached = Cache::store('array')->get($cacheKey);

    expect($firstView)->toBeInstanceOf(DocumentView::class)
        ->and($firstView?->block('hero.main.form')?->embed()?->resolved)->toBe(['csrf_token' => 'token-1', 'provider' => 'contact_form'])
        ->and($rawCached)->toBeArray()
        ->and($rawCached['sections'][0]['articles'][0]['blocks'][0]['payload']['resolved'])->toBe([]);

    // Second read uses cache (0 DB queries!) while dynamically re-executing EmbedResolver (token-2).
    DB::enableQueryLog();
    DB::flushQueryLog();
    $secondView = app(GetPublishedDocumentViewQuery::class)('page', 'cached-page');
    $hitQueries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($hitQueries)->toBeEmpty()
        ->and($secondView?->block('hero.main.form')?->embed()?->resolved)->toBe(['csrf_token' => 'token-2', 'provider' => 'contact_form'])
        ->and($embedFake->calls)->toBe(2);

    // When embeds are disabled, EmbedResolver::resolve() is skipped cleanly.
    config()->set('content.embeds.enabled', false);
    $disabledEmbedView = app(GetPublishedDocumentViewQuery::class)('page', 'cached-page');
    expect($disabledEmbedView?->block('hero.main.form')?->embed()?->resolved)->toBe([])
        ->and($embedFake->calls)->toBe(2);

    // When cache is disabled, reads hit DB and do not write to cache store.
    $cache->forgetForDocument('page', 'cached-page', DocumentState::Published);
    config()->set('content.cache.enabled', false);

    $uncachedView = app(GetPublishedDocumentViewQuery::class)('page', 'cached-page');
    expect($uncachedView)->toBeInstanceOf(DocumentView::class)
        ->and(Cache::store('array')->has($cacheKey))->toBeFalse();
});

it('does not cache missing documents and caches authorized draft views with zero DB queries on hit', function (): void {
    allowAllCycle5CacheAbilities();
    config()->set('content.cache.enabled', true);
    config()->set('content.cache.store', 'array');

    expect(app(GetPublishedDocumentViewQuery::class)('page', 'eventual'))->toBeNull();

    $draft = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'eventual',
    ]), 'editor-1');
    $section = app(CreateSectionAction::class)($draft, CreateSectionInput::fromValidated(['key' => 'main']), 'editor-1');
    $article = app(CreateArticleAction::class)($section, CreateArticleInput::fromValidated(['key' => 'lead']), 'editor-1');
    app(CreateBlockAction::class)($article, CreateBlockInput::fromValidated([
        'type' => 'text',
        'key' => 'copy',
        'payload' => ['content' => 'Draft copy', 'format' => TextFormat::Plain->value],
    ]), 'editor-1');

    $firstDraft = app(GetDraftDocumentViewQuery::class)('page', 'eventual', 'editor-1');
    expect($firstDraft?->block('main.lead.copy')?->text()?->content)->toBe('Draft copy');

    DB::enableQueryLog();
    DB::flushQueryLog();
    $secondDraft = app(GetDraftDocumentViewQuery::class)('page', 'eventual', 'editor-1');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($queries)->toBeEmpty()
        ->and($secondDraft?->block('main.lead.copy')?->text()?->content)->toBe('Draft copy');
});

it('invalidates DocumentViewCache post-commit across Cycle 3 and Cycle 4 mutations including both states on promotion', function (): void {
    allowAllCycle5CacheAbilities();
    config()->set('content.cache.enabled', true);
    config()->set('content.cache.store', 'array');

    $cache = app(DocumentViewCache::class);
    $pubKey = $cache->key('page', 'lifecycle', DocumentState::Published, includeHidden: false);
    $pubAllKey = $cache->key('page', 'lifecycle', DocumentState::Published, includeHidden: true);
    $draftKey = $cache->key('page', 'lifecycle', DocumentState::Draft, includeHidden: true);

    // 0. CreateDocumentAction evicts stale pre-existing cache key post-commit.
    $staleCreatedKey = $cache->key('page', 'prewarmed-create', DocumentState::Published, includeHidden: false);
    Cache::store('array')->put($staleCreatedKey, ['stale' => true], 60);
    app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'prewarmed-create',
        'state' => DocumentState::Published,
    ]), 'editor-1');
    expect(Cache::store('array')->has($staleCreatedKey))->toBeFalse();

    // 1. StartDraftAction invalidates any pre-existing draft cache key when creating a draft, then warm draft cache & mutate via Cycle 3 actions.
    Cache::store('array')->put($draftKey, ['stale' => true], 60);
    $draft = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'lifecycle',
    ]), 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeFalse();

    $sec1 = app(CreateSectionAction::class)($draft, CreateSectionInput::fromValidated(['key' => 'sec_one']), 'editor-1');
    $sec2 = app(CreateSectionAction::class)($draft, CreateSectionInput::fromValidated(['key' => 'sec_two']), 'editor-1');
    $art1 = app(CreateArticleAction::class)($sec1, CreateArticleInput::fromValidated(['key' => 'art_one']), 'editor-1');
    $textBlock = app(CreateBlockAction::class)($art1, CreateBlockInput::fromValidated([
        'type' => 'text',
        'key' => 'copy',
        'payload' => ['content' => 'v1', 'format' => TextFormat::Plain->value],
    ]), 'editor-1');
    $listBlock = app(CreateBlockAction::class)($art1, CreateBlockInput::fromValidated([
        'type' => 'list',
        'key' => 'items',
        'payload' => ['variant' => 'bullet'],
    ]), 'editor-1');

    // Warm draft cache -> UpdateSectionAction invalidates.
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeTrue();
    app(UpdateSectionAction::class)($sec1, UpdateSectionInput::fromValidated(['heading' => 'Updated']), 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeFalse();

    // Warm -> CreateArticleAction invalidates.
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    app(CreateArticleAction::class)($sec1, CreateArticleInput::fromValidated(['key' => 'art_two']), 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeFalse();

    // Warm -> UpdateBlockAction invalidates.
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    app(UpdateBlockAction::class)($textBlock, UpdateBlockInput::fromValidated(['payload' => ['content' => 'v2', 'format' => TextFormat::Plain->value]]), 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeFalse();

    // Warm -> ReorderSectionsAction invalidates.
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    app(ReorderSectionsAction::class)($draft, ReorderSectionsInput::fromValidated(['section_ids' => [$sec2->id, $sec1->id]]), 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeFalse();

    // Warm -> CreateListItemAction invalidates.
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    app(CreateListItemAction::class)($listBlock->listBlock()->firstOrFail(), CreateListItemInput::fromValidated(['label' => 'First']), 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeFalse();

    // Warm -> DeleteBlockAction invalidates.
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    app(DeleteBlockAction::class)($listBlock, 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeFalse();

    // Warm draft & published -> PromoteDraftAction invalidates BOTH draft and published keys!
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeTrue();

    $published = app(PromoteDraftAction::class)(PromoteDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'lifecycle',
    ]), 'publisher-1');

    expect(Cache::store('array')->has($draftKey))->toBeFalse()
        ->and(app(GetPublishedDocumentViewQuery::class)('page', 'lifecycle')?->block('sec_one.art_one.copy')?->text()?->content)->toBe('v2');

    // Warm published visible + all, start draft, mutate draft, warm draft, then replacement PromoteDraftAction invalidates BOTH.
    app(GetPublishedDocumentViewQuery::class)('page', 'lifecycle', includeHidden: false);
    app(GetPublishedDocumentViewQuery::class)('page', 'lifecycle', includeHidden: true);
    expect(Cache::store('array')->has($pubKey))->toBeTrue()
        ->and(Cache::store('array')->has($pubAllKey))->toBeTrue();

    $secondDraft = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'lifecycle',
    ]), 'editor-1');

    $draftSec = $secondDraft->sections()->where('key', 'sec_one')->firstOrFail();
    $draftArt = $draftSec->articles()->where('key', 'art_one')->firstOrFail();
    $draftText = $draftArt->blocks()->where('key', 'copy')->firstOrFail();
    app(UpdateBlockAction::class)($draftText, UpdateBlockInput::fromValidated(['payload' => ['content' => 'v3', 'format' => TextFormat::Plain->value]]), 'editor-1');

    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    expect(Cache::store('array')->has($draftKey))->toBeTrue()
        ->and(Cache::store('array')->has($pubKey))->toBeTrue();

    app(PromoteDraftAction::class)(PromoteDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'lifecycle',
    ]), 'publisher-1');

    expect(Cache::store('array')->has($draftKey))->toBeFalse()
        ->and(Cache::store('array')->has($pubKey))->toBeFalse()
        ->and(Cache::store('array')->has($pubAllKey))->toBeFalse()
        ->and(app(GetPublishedDocumentViewQuery::class)('page', 'lifecycle')?->block('sec_one.art_one.copy')?->text()?->content)->toBe('v3');

    // Start draft, warm both draft and published, then DiscardDraftAction invalidates ONLY draft and preserves published.
    app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'lifecycle',
    ]), 'editor-1');
    app(GetDraftDocumentViewQuery::class)('page', 'lifecycle', 'editor-1');
    expect(Cache::store('array')->has($pubKey))->toBeTrue()
        ->and(Cache::store('array')->has($draftKey))->toBeTrue();

    app(DiscardDraftAction::class)(DiscardDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'lifecycle',
    ]), 'editor-1');

    expect(Cache::store('array')->has($draftKey))->toBeFalse()
        ->and(Cache::store('array')->has($pubKey))->toBeTrue();

    // DeleteDocumentAction invalidates published cache.
    app(DeleteDocumentAction::class)($published, 'admin-1');
    expect(Cache::store('array')->has($pubKey))->toBeFalse()
        ->and(app(GetPublishedDocumentViewQuery::class)('page', 'lifecycle'))->toBeNull();
});

it('does not invalidate DocumentViewCache on rolled-back transactions or no-op mutations', function (): void {
    allowAllCycle5CacheAbilities();
    config()->set('content.cache.enabled', true);
    config()->set('content.cache.store', 'array');

    Event::fake([SectionUpdated::class, DraftStarted::class, DocumentPublished::class, DraftDiscarded::class]);

    $published = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'rollback-safe',
        'state' => DocumentState::Published,
    ]), 'actor-1');
    $section = app(CreateSectionAction::class)($published, CreateSectionInput::fromValidated([
        'key' => 'hero',
        'heading' => 'Original',
    ]), 'actor-1');

    $cache = app(DocumentViewCache::class);
    $pubKey = $cache->key('page', 'rollback-safe', DocumentState::Published, includeHidden: false);
    $draftKey = $cache->key('page', 'rollback-safe', DocumentState::Draft, includeHidden: true);

    // Warm published cache.
    app(GetPublishedDocumentViewQuery::class)('page', 'rollback-safe');
    expect(Cache::store('array')->has($pubKey))->toBeTrue();

    // 1. No-op UpdateSectionAction does not evict cache.
    app(UpdateSectionAction::class)($section, UpdateSectionInput::fromValidated(['heading' => 'Original']), 'actor-1');
    expect(Cache::store('array')->has($pubKey))->toBeTrue();

    // 2. Rolled-back mutation does not evict cache.
    expect(static function () use ($section): void {
        DB::transaction(static function () use ($section): void {
            app(UpdateSectionAction::class)($section, UpdateSectionInput::fromValidated(['heading' => 'Rolled Back']), 'actor-1');

            throw new RuntimeException('boom');
        });
    })->toThrow(RuntimeException::class);

    expect(Cache::store('array')->has($pubKey))->toBeTrue()
        ->and(app(GetPublishedDocumentViewQuery::class)('page', 'rollback-safe')?->section('hero')?->heading)->toBe('Original');

    // 3. Idempotent StartDraftAction and idempotent DiscardDraftAction(stale model) preserve draft cache.
    $draft = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'rollback-safe',
    ]), 'actor-1');
    app(GetDraftDocumentViewQuery::class)('page', 'rollback-safe', 'actor-1');
    expect(Cache::store('array')->has($draftKey))->toBeTrue();

    app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'rollback-safe',
    ]), 'actor-1');
    expect(Cache::store('array')->has($draftKey))->toBeTrue();

    $staleCopy = new Document;
    $staleCopy->forceFill([
        'id' => $draft->id + 9999,
        'documentable_type' => $draft->documentable_type,
        'documentable_id' => $draft->documentable_id,
        'state' => DocumentState::Draft,
    ]);
    $discarded = app(DiscardDraftAction::class)($staleCopy, 'actor-1');
    expect($discarded)->toBeFalse()
        ->and(Cache::store('array')->has($draftKey))->toBeTrue();
});
