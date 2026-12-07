<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Studeo\Content\Contracts\ContentActorResolver;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Events\DocumentBlueprintSynced;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Tests\HttpApiTestCase;

function allowAllCycle7HttpAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

function bindCycle7HttpActor(?string $actorId): void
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

it('executes the full document, draft lifecycle, blueprint sync, and CRUD hierarchy over HTTP JSON endpoints', function (): void {
    /** @var HttpApiTestCase $this */
    allowAllCycle7HttpAbilities();
    bindCycle7HttpActor('editor-1');

    // Create published document + conflict on duplicate.
    $docResponse = $this->postJson('/api/content/documents', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
        'state' => DocumentState::Published->value,
    ]);
    $docResponse->assertCreated()
        ->assertJsonPath('data.documentable_type', 'page')
        ->assertJsonPath('data.documentable_id', 'home')
        ->assertJsonPath('data.state', 'published')
        ->assertJsonPath('data.version', 1);
    $publishedId = (int) $docResponse->json('data.id');

    $this->postJson('/api/content/documents', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
        'state' => DocumentState::Published->value,
    ])->assertStatus(409)->assertJsonPath('error', 'state_conflict');

    // Sections CRUD + duplicate key + reorder.
    $heroSection = $this->postJson("/api/content/documents/{$publishedId}/sections", [
        'key' => 'hero',
        'heading' => 'Welcome',
        'variant' => 'dark',
    ])->assertCreated()->assertJsonPath('data.key', 'hero');
    $heroId = (int) $heroSection->json('data.id');

    $this->postJson("/api/content/documents/{$publishedId}/sections", [
        'key' => 'hero',
    ])->assertStatus(409)->assertJsonPath('error', 'duplicate_key');

    $hiddenSection = $this->postJson("/api/content/documents/{$publishedId}/sections", [
        'key' => 'hidden-band',
        'heading' => 'Secret Band',
        'is_visible' => false,
    ])->assertCreated();
    $hiddenId = (int) $hiddenSection->json('data.id');

    $this->patchJson("/api/content/sections/{$heroId}", [
        'heading' => 'Welcome Updated',
    ])->assertOk()
        ->assertJsonPath('data.heading', 'Welcome Updated')
        ->assertJsonPath('data.variant', 'dark');

    $this->putJson("/api/content/documents/{$publishedId}/sections/order", [
        'section_ids' => [$hiddenId, $heroId],
    ])->assertNoContent();

    $this->putJson("/api/content/documents/{$publishedId}/sections/order", [
        'section_ids' => [$heroId],
    ])->assertUnprocessable()->assertJsonPath('error', 'invalid_hierarchy');

    // Articles CRUD + reorder.
    $art1 = $this->postJson("/api/content/sections/{$heroId}/articles", [
        'key' => 'intro',
        'layout' => 'split',
        'heading' => 'Intro',
    ])->assertCreated();
    $art1Id = (int) $art1->json('data.id');

    $art2 = $this->postJson("/api/content/sections/{$heroId}/articles", [
        'key' => 'secondary',
        'layout' => 'stack',
    ])->assertCreated();
    $art2Id = (int) $art2->json('data.id');

    $this->patchJson("/api/content/articles/{$art1Id}", [
        'heading' => 'Intro Updated',
    ])->assertOk()
        ->assertJsonPath('data.layout', 'split')
        ->assertJsonPath('data.heading', 'Intro Updated');

    $this->putJson("/api/content/sections/{$heroId}/articles/order", [
        'article_ids' => [$art2Id, $art1Id],
    ])->assertNoContent();

    // Blocks CRUD + cross-slot reorder.
    $textBlock = $this->postJson("/api/content/articles/{$art1Id}/blocks", [
        'type' => 'text',
        'slot' => 'main',
        'key' => 'lead',
        'payload' => [
            'title' => 'Headline',
            'content' => '**Bold** copy',
            'format' => TextFormat::Markdown->value,
        ],
    ])->assertCreated()
        ->assertJsonPath('data.type', 'text')
        ->assertJsonPath('data.slot', 'main')
        ->assertJsonPath('data.payload.format', 'markdown');
    $textBlockId = (int) $textBlock->json('data.id');
    expect((string) $textBlock->json('data.payload.rendered_html'))->toContain('<strong>Bold</strong>');

    $ctaBlock = $this->postJson("/api/content/articles/{$art1Id}/blocks", [
        'type' => 'cta',
        'slot' => 'aside',
        'key' => 'action',
        'payload' => [
            'label' => 'Learn more',
            'url' => '/about',
        ],
    ])->assertCreated();
    $ctaBlockId = (int) $ctaBlock->json('data.id');

    $this->postJson("/api/content/articles/{$art1Id}/blocks", [
        'type' => 'unknown_widget',
        'payload' => [],
    ])->assertUnprocessable()->assertJsonPath('error', 'unsupported_block_type');

    $this->patchJson("/api/content/blocks/{$textBlockId}", [
        'payload' => [
            'title' => 'Headline Revised',
            'content' => 'Plain copy',
            'format' => TextFormat::Plain->value,
        ],
    ])->assertOk()->assertJsonPath('data.payload.title', 'Headline Revised');

    $this->putJson("/api/content/articles/{$art1Id}/blocks/order", [
        'slot' => 'main',
        'block_ids' => [$ctaBlockId, $textBlockId],
    ])->assertNoContent();

    // List block + ListItem CRUD + reorder.
    $listBlock = $this->postJson("/api/content/articles/{$art1Id}/blocks", [
        'type' => 'list',
        'slot' => 'main',
        'key' => 'features',
        'payload' => ['title' => 'Features', 'variant' => 'bullet'],
    ])->assertCreated();
    $listBlockId = (int) $listBlock->json('data.id');

    // Non-list block rejects list-item creation.
    $this->postJson("/api/content/blocks/{$textBlockId}/list-items", [
        'label' => 'Invalid',
    ])->assertNotFound()->assertJsonPath('error', 'not_found');

    $parentItem = $this->postJson("/api/content/blocks/{$listBlockId}/list-items", [
        'label' => 'Parent Item',
        'url' => 'https://example.test/docs',
    ])->assertCreated();
    $parentItemId = (int) $parentItem->json('data.id');

    $childItem = $this->postJson("/api/content/blocks/{$listBlockId}/list-items", [
        'parent_id' => $parentItemId,
        'label' => 'Child Item',
    ])->assertCreated()->assertJsonPath('data.parent_id', $parentItemId);
    $childItemId = (int) $childItem->json('data.id');

    // Cycle check via HTTP.
    $this->patchJson("/api/content/list-items/{$parentItemId}", [
        'parent_id' => $childItemId,
    ])->assertUnprocessable()->assertJsonPath('error', 'invalid_hierarchy');

    $this->patchJson("/api/content/list-items/{$childItemId}", [
        'label' => 'Child Updated',
    ])->assertOk()->assertJsonPath('data.label', 'Child Updated');

    $this->putJson("/api/content/blocks/{$listBlockId}/list-items/order", [
        'parent_id' => null,
        'item_ids' => [$parentItemId],
    ])->assertNoContent();

    // Published query works unauthenticated and ignores ?include_hidden=1.
    bindCycle7HttpActor(null);
    $publishedView = $this->getJson('/api/content/documents/published?documentable_type=page&documentable_id=home&include_hidden=1')
        ->assertOk()
        ->assertJsonCount(1, 'data.sections')
        ->assertJsonPath('data.sections.0.key', 'hero');
    expect($publishedView->json('data.sections.0.articles.1.blocks.0.key'))->toBe('action');

    $this->getJson("/api/content/documents/{$publishedId}")
        ->assertOk()
        ->assertJsonPath('data.id', $publishedId);

    $this->getJson('/api/content/documents/999999')
        ->assertNotFound()
        ->assertJsonPath('error', 'not_found');

    // Authenticated draft lifecycle: start (201), repeat start (200), read draft (200 with hidden), edit, promote, discard.
    bindCycle7HttpActor('editor-1');

    $this->getJson('/api/content/documents/draft?documentable_type=page&documentable_id=home')
        ->assertNotFound()->assertJsonPath('error', 'not_found');

    $draftRes1 = $this->postJson('/api/content/documents/draft/start', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
    ])->assertCreated()->assertJsonPath('data.state', 'draft');
    $draftId = (int) $draftRes1->json('data.id');

    $this->postJson('/api/content/documents/draft/start', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
    ])->assertOk()->assertJsonPath('data.id', $draftId);

    $this->getJson('/api/content/documents/draft?documentable_type=page&documentable_id=home')
        ->assertOk()
        ->assertJsonCount(2, 'data.sections');

    $this->getJson("/api/content/documents/{$draftId}")
        ->assertOk()
        ->assertJsonPath('data.id', $draftId);

    // Mutate draft section and promote.
    $draftHeroId = (int) $draftRes1->json('data.sections.1.id');
    $this->patchJson("/api/content/sections/{$draftHeroId}", [
        'heading' => 'Draft Promoted Heading',
    ])->assertOk();

    $promoted = $this->postJson('/api/content/documents/draft/promote', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
    ])->assertOk()
        ->assertJsonPath('data.state', 'published')
        ->assertJsonPath('data.version', 18);

    $promotedSections = $promoted->json('data.sections');
    $promotedHiddenSectionId = (int) Section::query()
        ->where('document_id', $publishedId)
        ->where('is_visible', false)
        ->value('id');
    $promotedArt2Id = (int) $promotedSections[0]['articles'][0]['id'];
    $promotedCtaBlockId = (int) $promotedSections[0]['articles'][1]['blocks'][0]['id'];
    $promotedChildItemId = (int) $promotedSections[0]['articles'][1]['blocks'][2]['payload']['items'][0]['children'][0]['id'];

    $this->getJson('/api/content/documents/published?documentable_type=page&documentable_id=home')
        ->assertOk()
        ->assertJsonPath('data.sections.0.heading', 'Draft Promoted Heading');

    // Promote/discard without active draft returns 409 state_conflict.
    $this->postJson('/api/content/documents/draft/promote', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
    ])->assertStatus(409)->assertJsonPath('error', 'state_conflict');

    $this->postJson('/api/content/documents/draft/discard', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
    ])->assertStatus(409)->assertJsonPath('error', 'state_conflict');

    // Start new draft then discard (204).
    $this->postJson('/api/content/documents/draft/start', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
    ])->assertCreated();

    $this->postJson('/api/content/documents/draft/discard', [
        'documentable_type' => 'page',
        'documentable_id' => 'home',
    ])->assertNoContent();

    // Deletes work cleanly on promoted records.
    $this->deleteJson("/api/content/list-items/{$promotedChildItemId}")->assertNoContent();
    $this->deleteJson("/api/content/blocks/{$promotedCtaBlockId}")->assertNoContent();
    $this->deleteJson("/api/content/articles/{$promotedArt2Id}")->assertNoContent();
    $this->deleteJson("/api/content/sections/{$promotedHiddenSectionId}")->assertNoContent();
    $this->deleteJson("/api/content/documents/{$publishedId}")->assertNoContent();
});

it('supports blueprint sync, repeatable article stamping, media uploads, and ActorContext isolation across requests', function (): void {
    /** @var HttpApiTestCase $this */
    allowAllCycle7HttpAbilities();
    bindCycle7HttpActor('editor-1');

    $blueprint = DocumentBlueprint::make('showcase.page')
        ->capabilities(ContentCapabilities::locked())
        ->section('faq', static function (SectionBlueprint $section): void {
            $section->repeatableArticle(static function (ArticleBlueprint $article): void {
                $article->layout('accordion')
                    ->text('question', ['content' => 'Question', 'format' => TextFormat::Plain]);
            }, min: 1, max: 2);
        });
    app(BlueprintRegistry::class)->register($blueprint);

    $docRes = $this->postJson('/api/content/documents', [
        'documentable_type' => 'page',
        'documentable_id' => 'faq',
        'state' => 'published',
    ])->assertCreated();
    $documentId = (int) $docRes->json('data.id');

    // Missing blueprint key throws 422 invalid_blueprint.
    $this->postJson("/api/content/documents/{$documentId}/blueprint-sync", [])
        ->assertUnprocessable()
        ->assertJsonPath('error', 'invalid_blueprint');

    // Unregistered blueprint key throws 404 not_found.
    $this->postJson("/api/content/documents/{$documentId}/blueprint-sync", [
        'blueprint_key' => 'missing.blueprint',
    ])->assertNotFound()->assertJsonPath('error', 'not_found');

    // Sync registered blueprint + idempotent repeat.
    $sync1 = $this->postJson("/api/content/documents/{$documentId}/blueprint-sync", [
        'blueprint_key' => 'showcase.page',
    ])->assertOk()
        ->assertJsonPath('data.blueprint_key', 'showcase.page')
        ->assertJsonPath('data.changed', true)
        ->assertJsonPath('data.created_sections', 1)
        ->assertJsonPath('data.created_articles', 1)
        ->assertJsonPath('data.created_blocks', 1);

    Event::fake([DocumentBlueprintSynced::class]);
    $this->postJson("/api/content/documents/{$documentId}/blueprint-sync", [])
        ->assertOk()
        ->assertJsonPath('data.changed', false)
        ->assertJsonPath('data.created_sections', 0);
    Event::assertNotDispatched(DocumentBlueprintSynced::class);

    $viewRes = $this->getJson("/api/content/documents/{$documentId}")->assertOk();
    $faqSectionId = (int) $viewRes->json('data.sections.0.id');

    // Stamp repeatable article up to max (2), then reject 3rd with 403 capability_violation.
    $this->postJson("/api/content/sections/{$faqSectionId}/articles/stamp", [
        'key' => 'q-two',
        'heading' => 'Second Question',
    ])->assertCreated()
        ->assertJsonPath('data.key', 'q-two')
        ->assertJsonPath('data.blocks.0.key', 'question');

    $this->postJson("/api/content/sections/{$faqSectionId}/articles/stamp", [
        'key' => 'q-three',
    ])->assertForbidden()->assertJsonPath('error', 'capability_violation');

    // Media upload endpoint using ContentMediaResolver fake.
    app()->instance(ContentMediaResolver::class, new class implements ContentMediaResolver
    {
        public function resolve(string $mediaRef, ?string $preset = null): ?ResolvedMediaData
        {
            return null;
        }

        public function resolveMany(array $references): array
        {
            return [];
        }

        public function store(string|SplFileInfo $source, ?string $preset = null): StoredMediaData
        {
            return new StoredMediaData(
                mediaRef: 'images/fake-01',
                preset: $preset ?? 'image',
                url: 'https://cdn.example.test/images/fake-01/1280.webp',
                srcset: 'https://cdn.example.test/images/fake-01/640.webp 640w',
                width: 1280,
                height: 720,
                mimeType: 'image/webp',
            );
        }

        public function delete(string $mediaRef, ?string $preset = null): void {}

        public function requirements(?string $preset = null): ?MediaRequirementsData
        {
            return null;
        }
    });

    $this->post('/api/content/media', [
        'file' => UploadedFile::fake()->image('hero.png', 100, 100),
        'preset' => 'hero',
        'documentable_type' => 'page',
        'documentable_id' => 'faq',
    ], ['Accept' => 'application/json'])
        ->assertCreated()
        ->assertJsonPath('data.media_ref', 'images/fake-01')
        ->assertJsonPath('data.preset', 'hero');

    config()->set('content.media.uploads_enabled', false);
    app()->forgetInstance(ContentMediaResolver::class);

    $this->post('/api/content/media', [
        'file' => UploadedFile::fake()->image('blocked.png', 50, 50),
    ], ['Accept' => 'application/json'])
        ->assertUnprocessable()
        ->assertJsonPath('error', 'media_error');

    // ActorContext isolation across consecutive HTTP requests: authenticated then unauthenticated.
    expect(app(ActorContext::class)->id())->toBe('editor-1');
    bindCycle7HttpActor(null);

    $this->postJson('/api/content/documents', [
        'documentable_type' => 'page',
        'documentable_id' => 'should-fail',
    ])->assertUnauthorized()->assertJsonPath('error', 'unauthenticated');

    expect(app(ActorContext::class)->id())->toBeNull();
});
