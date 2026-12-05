<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Studeo\Content\Actions\CreateArticleAction;
use Studeo\Content\Actions\CreateBlockAction;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\CreateListItemAction;
use Studeo\Content\Actions\CreateSectionAction;
use Studeo\Content\Contracts\ContentActorResolver;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Data\CreateSectionInput;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Events\BlockUpdated;
use Studeo\Content\Events\SectionUpdated;
use Studeo\Content\Models\Document;
use Studeo\Content\Queries\GetPublishedDocumentViewQuery;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Services\DocumentViewCache;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Support\DenyAllContentAuthorizer;
use Studeo\Content\Tests\HttpApiTestCase;

function allowAllCycle7SecurityAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

function bindCycle7SecurityActor(?string $actorId): void
{
    app()->bind(ContentActorResolver::class, static fn (): ContentActorResolver => new class($actorId) implements ContentActorResolver
    {
        public function __construct(private readonly ?string $actorId) {}

        public function resolveActorId(): ?string
        {
            return $this->actorId;
        }
    });
}

it('rejects unauthenticated requests (401) and DenyAllContentAuthorizer requests (403) across all protected HTTP endpoints', function (): void {
    /** @var HttpApiTestCase $this */
    allowAllCycle7SecurityAbilities();

    $draft = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'auth-matrix',
        'state' => DocumentState::Draft,
    ]), 'seed-actor');
    $section = app(CreateSectionAction::class)($draft, CreateSectionInput::fromValidated(['key' => 'sec']), 'seed-actor');
    $article = app(CreateArticleAction::class)($section, CreateArticleInput::fromValidated(['key' => 'art']), 'seed-actor');
    $block = app(CreateBlockAction::class)($article, CreateBlockInput::fromValidated(['type' => 'list', 'key' => 'lst']), 'seed-actor');
    $listBlock = $block->listBlock()->firstOrFail();
    $item = app(CreateListItemAction::class)($listBlock, CreateListItemInput::fromValidated(['label' => 'Item']), 'seed-actor');
    $versionBeforeRequests = (int) $draft->fresh()?->version;

    $requests = [
        ['GET', '/api/content/documents/draft?documentable_type=page&documentable_id=auth-matrix', []],
        ['GET', "/api/content/documents/{$draft->id}", []],
        ['POST', '/api/content/documents', ['documentable_type' => 'page', 'documentable_id' => 'other']],
        ['DELETE', "/api/content/documents/{$draft->id}", []],
        ['POST', '/api/content/documents/draft/start', ['documentable_type' => 'page', 'documentable_id' => 'other']],
        ['POST', '/api/content/documents/draft/promote', ['documentable_type' => 'page', 'documentable_id' => 'auth-matrix']],
        ['POST', '/api/content/documents/draft/discard', ['documentable_type' => 'page', 'documentable_id' => 'auth-matrix']],
        ['POST', "/api/content/documents/{$draft->id}/blueprint-sync", ['blueprint_key' => 'x']],
        ['POST', "/api/content/documents/{$draft->id}/sections", ['key' => 'new-sec']],
        ['PATCH', "/api/content/sections/{$section->id}", ['heading' => 'Changed']],
        ['PUT', "/api/content/documents/{$draft->id}/sections/order", ['section_ids' => [$section->id]]],
        ['DELETE', "/api/content/sections/{$section->id}", []],
        ['POST', "/api/content/sections/{$section->id}/articles", ['key' => 'new-art']],
        ['POST', "/api/content/sections/{$section->id}/articles/stamp", ['key' => 'stamped']],
        ['PATCH', "/api/content/articles/{$article->id}", ['heading' => 'Changed']],
        ['PUT', "/api/content/sections/{$section->id}/articles/order", ['article_ids' => [$article->id]]],
        ['DELETE', "/api/content/articles/{$article->id}", []],
        ['POST', "/api/content/articles/{$article->id}/blocks", ['type' => 'text', 'payload' => ['content' => 'x']]],
        ['PATCH', "/api/content/blocks/{$block->id}", ['is_visible' => false]],
        ['PUT', "/api/content/articles/{$article->id}/blocks/order", ['slot' => 'default', 'block_ids' => [$block->id]]],
        ['DELETE', "/api/content/blocks/{$block->id}", []],
        ['POST', "/api/content/blocks/{$block->id}/list-items", ['label' => 'Another']],
        ['PATCH', "/api/content/list-items/{$item->id}", ['label' => 'Changed']],
        ['PUT', "/api/content/blocks/{$block->id}/list-items/order", ['item_ids' => [$item->id]]],
        ['DELETE', "/api/content/list-items/{$item->id}", []],
    ];

    // 1. Missing actor -> 401 across all 26 protected endpoints.
    bindCycle7SecurityActor(null);

    foreach ($requests as [$method, $uri, $payload]) {
        $this->json($method, $uri, $payload)
            ->assertUnauthorized()
            ->assertJsonPath('error', 'unauthenticated');
    }

    $this->post('/api/content/media', [
        'file' => UploadedFile::fake()->image('unauth.png', 10, 10),
    ], ['Accept' => 'application/json'])
        ->assertUnauthorized()
        ->assertJsonPath('error', 'unauthenticated');

    // 2. Authenticated actor with default DenyAllContentAuthorizer -> 403 across all 26 protected endpoints.
    bindCycle7SecurityActor('unauthorized-actor');
    app()->bind(ContentAuthorizer::class, DenyAllContentAuthorizer::class);

    foreach ($requests as [$method, $uri, $payload]) {
        $this->json($method, $uri, $payload)
            ->assertForbidden()
            ->assertJsonPath('error', 'forbidden');
    }

    $this->post('/api/content/media', [
        'file' => UploadedFile::fake()->image('deny.png', 10, 10),
    ], ['Accept' => 'application/json'])
        ->assertForbidden()
        ->assertJsonPath('error', 'forbidden');

    expect(Document::query()->whereKey($draft->id)->value('version'))->toBe($versionBeforeRequests)
        ->and($section->fresh()?->heading)->toBeNull();
});

it('enforces blueprint capabilities, XSS sanitization, safe URIs, format rules, embed safety, media LFI rejection, and no-op suppression over HTTP', function (): void {
    /** @var HttpApiTestCase $this */
    allowAllCycle7SecurityAbilities();
    bindCycle7SecurityActor('editor-1');

    $lockedBp = DocumentBlueprint::make('locked.brochure')
        ->capabilities(ContentCapabilities::locked())
        ->section('hero', static function (SectionBlueprint $section): void {
            $section->article('main', static function (ArticleBlueprint $article): void {
                $article->text('body', ['content' => 'Initial', 'format' => TextFormat::Html])
                    ->image('photo', ['alt_text' => 'Photo'])
                    ->cta('button', ['label' => 'Go', 'url' => '/start']);
            });
        });
    app(BlueprintRegistry::class)->register($lockedBp);

    $docRes = $this->postJson('/api/content/documents', [
        'documentable_type' => 'page',
        'documentable_id' => 'security-check',
        'state' => 'published',
    ])->assertCreated();
    $documentId = (int) $docRes->json('data.id');

    $this->postJson("/api/content/documents/{$documentId}/blueprint-sync", [
        'blueprint_key' => 'locked.brochure',
    ])->assertOk();

    $view = $this->getJson("/api/content/documents/{$documentId}")->assertOk();
    $sectionId = (int) $view->json('data.sections.0.id');
    $articleId = (int) $view->json('data.sections.0.articles.0.id');
    $textBlockId = (int) $view->json('data.sections.0.articles.0.blocks.0.id');
    $imageBlockId = (int) $view->json('data.sections.0.articles.0.blocks.1.id');
    $ctaBlockId = (int) $view->json('data.sections.0.articles.0.blocks.2.id');

    // Locked blueprint rejects structural mutations with 403 capability_violation, while FormRequest still catches format errors first (422).
    $this->postJson("/api/content/documents/{$documentId}/sections", ['key' => 'Invalid.Key'])
        ->assertUnprocessable()->assertJsonValidationErrors(['key']);
    $this->postJson("/api/content/documents/{$documentId}/sections", ['key' => 'extra'])
        ->assertForbidden()->assertJsonPath('error', 'capability_violation');
    $this->postJson("/api/content/sections/{$sectionId}/articles", ['key' => 'extra'])
        ->assertForbidden()->assertJsonPath('error', 'capability_violation');
    $this->postJson("/api/content/articles/{$articleId}/blocks", ['type' => 'text', 'payload' => ['content' => 'hi']])
        ->assertForbidden()->assertJsonPath('error', 'capability_violation');
    $this->deleteJson("/api/content/blocks/{$textBlockId}")
        ->assertForbidden()->assertJsonPath('error', 'capability_violation');

    // Content update IS allowed and XSS payloads are sanitized.
    $xssRes = $this->patchJson("/api/content/blocks/{$textBlockId}", [
        'payload' => [
            'content' => '<p onclick="alert(1)">Hello <script>alert(2)</script><a href="javascript:alert(3)">bad</a></p>',
            'format' => TextFormat::Html->value,
        ],
    ])->assertOk();
    $rendered = (string) $xssRes->json('data.payload.rendered_html');
    expect($rendered)->toContain('Hello');
    expect($rendered)->not->toContain('<script', 'onclick', 'javascript:');

    // Unsafe URIs and invalid focal coordinates rejected with 422.
    foreach (['javascript:alert(1)', 'data:text/html,<script>', 'vbscript:msgbox(1)', 'file:///etc/passwd', '//evil.test/phish'] as $badUrl) {
        $this->patchJson("/api/content/blocks/{$ctaBlockId}", [
            'payload' => ['label' => 'Click', 'url' => $badUrl],
        ])->assertUnprocessable();

        $this->patchJson("/api/content/blocks/{$imageBlockId}", [
            'payload' => ['link_url' => $badUrl],
        ])->assertUnprocessable()->assertJsonValidationErrors(['payload.link_url']);
    }

    foreach ([-1, 100.01, 'not-a-number'] as $badFocal) {
        $this->patchJson("/api/content/blocks/{$imageBlockId}", [
            'payload' => ['focal_x' => $badFocal],
        ])->assertUnprocessable()->assertJsonValidationErrors(['payload.focal_x']);
    }

    // Freeform document for format rules, embed safety, media LFI, and no-op cache/event suppression.
    $freeformDoc = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'freeform-sec',
        'state' => DocumentState::Published,
    ]), 'editor-1');
    $freeformSec = app(CreateSectionAction::class)($freeformDoc, CreateSectionInput::fromValidated(['key' => 'main', 'heading' => 'Same']), 'editor-1');
    $freeformArt = app(CreateArticleAction::class)($freeformSec, CreateArticleInput::fromValidated(['key' => 'body']), 'editor-1');

    // Invalid key/slot/type formats -> 422.
    $this->postJson("/api/content/documents/{$freeformDoc->id}/sections", [
        'key' => 'Invalid.Key',
    ])->assertUnprocessable()->assertJsonValidationErrors(['key']);

    $this->postJson("/api/content/articles/{$freeformArt->id}/blocks", [
        'type' => 'text',
        'slot' => 'Bad Slot!',
        'payload' => ['content' => 'hi'],
    ])->assertUnprocessable()->assertJsonValidationErrors(['slot']);

    // Disabled embed fails closed (422 invalid_embed).
    $this->postJson("/api/content/articles/{$freeformArt->id}/blocks", [
        'type' => 'embed',
        'payload' => ['provider' => 'youtube', 'reference' => 'abc123'],
    ])->assertUnprocessable()->assertJsonPath('error', 'invalid_embed');

    // Enabled embed with default NullEmbedResolver still fails closed.
    config()->set('content.embeds.enabled', true);
    $this->postJson("/api/content/articles/{$freeformArt->id}/blocks", [
        'type' => 'embed',
        'payload' => ['provider' => 'youtube', 'reference' => 'abc123'],
    ])->assertUnprocessable()->assertJsonPath('error', 'invalid_embed');

    // Custom allowlisted EmbedResolver still rejects <script>, <iframe>, and non-scalar params.
    app()->instance(EmbedResolver::class, new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            return $params;
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return ['ok' => true];
        }
    });
    app()->forgetInstance(BlockTypeRegistry::class);

    $this->postJson("/api/content/articles/{$freeformArt->id}/blocks", [
        'type' => 'embed',
        'payload' => ['provider' => 'map', 'reference' => '<script>alert(1)</script>'],
    ])->assertUnprocessable()->assertJsonPath('error', 'invalid_embed');

    $this->postJson("/api/content/articles/{$freeformArt->id}/blocks", [
        'type' => 'embed',
        'payload' => ['provider' => 'map', 'params' => ['html' => '<iframe src="x"></iframe>']],
    ])->assertUnprocessable()->assertJsonPath('error', 'invalid_embed');

    $this->postJson("/api/content/articles/{$freeformArt->id}/blocks", [
        'type' => 'embed',
        'payload' => ['provider' => 'map', 'params' => ['nested' => ['a' => 'b']]],
    ])->assertUnprocessable()->assertJsonPath('error', 'invalid_embed');

    // Media upload rejects local file path string attempts (LFI protection).
    $this->postJson('/api/content/media', [
        'source' => '/etc/passwd',
    ])->assertUnprocessable();

    $this->postJson('/api/content/media', [
        'file' => '/etc/passwd',
    ])->assertUnprocessable();

    // No-op PATCH suppresses domain events, version bumps, and cache invalidation.
    config()->set('content.cache.enabled', true);
    config()->set('content.cache.store', 'array');

    app(GetPublishedDocumentViewQuery::class)('page', 'freeform-sec');
    $cacheKey = app(DocumentViewCache::class)->key('page', 'freeform-sec', DocumentState::Published, false);
    expect(Cache::store('array')->has($cacheKey))->toBeTrue();

    $versionBefore = (int) $freeformDoc->fresh()?->version;
    Event::fake([SectionUpdated::class, BlockUpdated::class]);

    $this->patchJson("/api/content/sections/{$freeformSec->id}", [
        'heading' => 'Same',
    ])->assertOk();

    expect((int) $freeformDoc->fresh()?->version)->toBe($versionBefore)
        ->and(Cache::store('array')->has($cacheKey))->toBeTrue();
    Event::assertNotDispatched(SectionUpdated::class);
    Event::assertNotDispatched(BlockUpdated::class);
});
