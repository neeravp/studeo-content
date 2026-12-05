<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Studeo\Content\Actions\CreateArticleAction;
use Studeo\Content\Actions\CreateBlockAction;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\CreateListItemAction;
use Studeo\Content\Actions\CreateSectionAction;
use Studeo\Content\Actions\DiscardDraftAction;
use Studeo\Content\Actions\PromoteDraftAction;
use Studeo\Content\Actions\StartDraftAction;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Actions\UpdateSectionAction;
use Studeo\Content\Actions\UploadContentMediaAction;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Data\CreateSectionInput;
use Studeo\Content\Data\DiscardDraftInput;
use Studeo\Content\Data\PromoteDraftInput;
use Studeo\Content\Data\StartDraftInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Data\UpdateSectionInput;
use Studeo\Content\Data\UploadContentMediaInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Events\DocumentPublished;
use Studeo\Content\Events\DraftDiscarded;
use Studeo\Content\Events\DraftStarted;
use Studeo\Content\Exceptions\StateConflictException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Support\DenyAllContentAuthorizer;

/**
 * @return list<class-string>
 */
function cycle4EventClasses(): array
{
    return [
        DraftStarted::class,
        DocumentPublished::class,
        DraftDiscarded::class,
    ];
}

function allowAllCycle4LifecycleAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

/**
 * @param  list<ContentAbility>  $abilities
 */
function allowOnlyCycle4Abilities(array $abilities): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class($abilities) implements ContentAuthorizer
    {
        /**
         * @param  list<ContentAbility>  $abilities
         */
        public function __construct(private readonly array $abilities) {}

        public function allows(ContentAuthorizationContext $context): bool
        {
            return in_array($context->ability, $this->abilities, true);
        }
    });
}

/**
 * @return list<ContentAbility>
 */
function allCycle4OtherAbilities(ContentAbility $excluded): array
{
    return array_values(array_filter(
        ContentAbility::cases(),
        static fn (ContentAbility $ability): bool => $ability !== $excluded,
    ));
}

function cycle4PngBytes(int $width = 160, int $height = 120): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#334155'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

it('declares Cycle 4 Event classes as final readonly with scalar or enum properties only', function (): void {
    foreach (cycle4EventClasses() as $eventClass) {
        $reflection = new ReflectionClass($eventClass);
        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue();

        foreach ($reflection->getProperties() as $property) {
            $type = $property->getType();
            expect($type)->toBeInstanceOf(ReflectionNamedType::class);

            /** @var ReflectionNamedType $type */
            $typeName = $type->getName();
            expect(
                $type->isBuiltin()
                || is_subclass_of($typeName, BackedEnum::class),
            )->toBeTrue();
            expect(is_subclass_of($typeName, Model::class))->toBeFalse();
            expect(is_subclass_of($typeName, DateTimeInterface::class))->toBeFalse();
        }
    }
});

it('fails closed on StartDraftAction, PromoteDraftAction, and DiscardDraftAction when unauthorized and validates target inputs', function (): void {
    $draftDoc = Document::factory()->draft()->create([
        'documentable_type' => 'page',
        'documentable_id' => 'auth-target',
    ]);

    $cases = [
        [
            ContentAbility::DocumentCreate,
            static fn (): mixed => app(StartDraftAction::class)(
                StartDraftInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => 'auth-target']),
                'actor-1',
            ),
        ],
        [
            ContentAbility::DocumentPublish,
            static fn (): mixed => app(PromoteDraftAction::class)(
                PromoteDraftInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => 'auth-target']),
                'actor-1',
            ),
        ],
        [
            ContentAbility::DocumentDiscardDraft,
            static fn (): mixed => app(DiscardDraftAction::class)(
                DiscardDraftInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => 'auth-target']),
                'actor-1',
            ),
        ],
        [
            ContentAbility::DocumentDiscardDraft,
            static fn (): mixed => app(DiscardDraftAction::class)($draftDoc, 'actor-1'),
        ],
    ];

    foreach ($cases as [$ability, $invoke]) {
        expect($invoke)->toThrow(AuthorizationException::class);
    }

    try {
        foreach ($cases as [$ability, $invoke]) {
            allowOnlyCycle4Abilities(allCycle4OtherAbilities($ability));
            expect($invoke)->toThrow(AuthorizationException::class);
        }

        allowAllCycle4LifecycleAbilities();

        expect(fn () => app(StartDraftAction::class)(
            StartDraftInput::fromValidated(['documentable_type' => '', 'documentable_id' => '1']),
            'actor-1',
        ))->toThrow(ValidationException::class)
            ->and(fn () => app(PromoteDraftAction::class)(
                PromoteDraftInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => '   ']),
                'actor-1',
            ))->toThrow(ValidationException::class)
            ->and(fn () => app(DiscardDraftAction::class)(
                DiscardDraftInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => str_repeat('a', 65)]),
                'actor-1',
            ))->toThrow(ValidationException::class);
    } finally {
        app()->bind(ContentAuthorizer::class, DenyAllContentAuthorizer::class);
    }
});

it('lazily initializes idempotent drafts with or without a published document and preserves draft edits across repeated starts', function (): void {
    allowAllCycle4LifecycleAbilities();
    Event::fake(cycle4EventClasses());

    $startDraft = app(StartDraftAction::class);

    // 1. Unpublished entity initializes an empty draft and dispatches DraftStarted once.
    $emptyDraft = $startDraft(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'unpublished-page',
        'blueprint_key' => 'article',
    ]), 'actor-1');

    expect($emptyDraft->state)->toBe(DocumentState::Draft)
        ->and($emptyDraft->published_at)->toBeNull()
        ->and($emptyDraft->version)->toBe(1)
        ->and($emptyDraft->blueprint_key)->toBe('article')
        ->and(Section::query()->where('document_id', $emptyDraft->id)->count())->toBe(0);

    Event::assertDispatched(
        DraftStarted::class,
        static fn (DraftStarted $event): bool => $event->draftDocumentId === $emptyDraft->id
            && $event->sourcePublishedDocumentId === null
            && $event->documentableType === 'page'
            && $event->documentableId === 'unpublished-page'
            && $event->clonedFromPublished === false
            && $event->actorId === 'actor-1',
    );

    // Calling StartDraftAction again returns the existing draft without dispatching DraftStarted again.
    Event::fake(cycle4EventClasses());
    $repeatedEmptyDraft = $startDraft(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'unpublished-page',
        'blueprint_key' => 'other-ignored',
    ]), 'actor-2');

    expect($repeatedEmptyDraft->id)->toBe($emptyDraft->id)
        ->and($repeatedEmptyDraft->blueprint_key)->toBe('article');
    Event::assertNotDispatched(DraftStarted::class);

    // 2. Published entity lazily deep-clones its tree, inherits blueprint_key, and protects draft edits on repeat calls.
    Event::fake(cycle4EventClasses());
    $startDraft = app(StartDraftAction::class);

    $published = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'live-page',
        'state' => DocumentState::Published,
        'blueprint_key' => 'landing',
    ]), 'actor-1');

    $pubSection = app(CreateSectionAction::class)($published, CreateSectionInput::fromValidated([
        'key' => 'hero',
        'heading' => 'Live Hero',
    ]), 'actor-1');
    $pubArticle = app(CreateArticleAction::class)($pubSection, CreateArticleInput::fromValidated([
        'key' => 'main',
        'heading' => 'Live Article',
    ]), 'actor-1');
    app(CreateBlockAction::class)($pubArticle, CreateBlockInput::fromValidated([
        'type' => 'text',
        'key' => 'intro',
        'payload' => ['content' => 'Live Body'],
    ]), 'actor-1');

    $clonedDraft = $startDraft(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'live-page',
    ]), 'editor-1');

    expect($clonedDraft->id)->not->toBe($published->id)
        ->and($clonedDraft->state)->toBe(DocumentState::Draft)
        ->and($clonedDraft->blueprint_key)->toBe('landing')
        ->and($clonedDraft->published_at)->toBeNull()
        ->and($clonedDraft->version)->toBe(1);

    Event::assertDispatched(
        DraftStarted::class,
        static fn (DraftStarted $event): bool => $event->draftDocumentId === $clonedDraft->id
            && $event->sourcePublishedDocumentId === $published->id
            && $event->clonedFromPublished === true
            && $event->actorId === 'editor-1',
    );

    $draftSection = Section::query()->where('document_id', $clonedDraft->id)->where('key', 'hero')->firstOrFail();
    app(UpdateSectionAction::class)($draftSection, UpdateSectionInput::fromValidated(['heading' => 'Draft Hero Edited']), 'editor-1');

    // Repeated StartDraftAction must NOT overwrite the edited draft or dispatch DraftStarted.
    Event::fake(cycle4EventClasses());
    $secondDraftCall = $startDraft(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'live-page',
    ]), 'editor-1');

    expect($secondDraftCall->id)->toBe($clonedDraft->id)
        ->and($draftSection->fresh()?->heading)->toBe('Draft Hero Edited')
        ->and($pubSection->fresh()?->heading)->toBe('Live Hero');
    Event::assertNotDispatched(DraftStarted::class);
});

it('promotes drafts atomically for initial publish and live replacement without unique key collisions while preserving nested lists and custom blocks', function (): void {
    allowAllCycle4LifecycleAbilities();
    $registry = app(BlockTypeRegistry::class);
    $registry->register(new class implements BlockTypeDefinition
    {
        public function type(): string
        {
            return 'badge_note';
        }

        public function modelClass(): string
        {
            return TextBlock::class;
        }

        public function defaultPayload(): array
        {
            return ['badge' => 'new'];
        }

        public function validatePayload(array $payload): array
        {
            return ['badge' => (string) ($payload['badge'] ?? 'new')];
        }

        public function persist(int $blockId, array $payload): Model
        {
            return TextBlock::query()->updateOrCreate(
                ['block_id' => $blockId],
                ['title' => 'badge', 'content' => (string) ($payload['badge'] ?? 'new'), 'format' => TextFormat::Plain->value],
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
            return ['badge' => $typedBlock->content];
        }

        public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
        {
            return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
        }
    });

    Event::fake(cycle4EventClasses());
    $startDraft = app(StartDraftAction::class);
    $promote = app(PromoteDraftAction::class);

    // Promoting when no draft exists throws StateConflictException.
    expect(fn () => $promote(PromoteDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'missing-draft',
    ]), 'actor-1'))->toThrow(StateConflictException::class, 'No active draft document exists');

    // Initial publish from a draft-only document.
    $initialDraft = $startDraft(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'promote-page',
        'blueprint_key' => 'landing',
    ]), 'actor-1');
    $draftSec = app(CreateSectionAction::class)($initialDraft, CreateSectionInput::fromValidated([
        'key' => 'hero',
        'heading' => 'Initial Live',
    ]), 'actor-1');
    $draftArt = app(CreateArticleAction::class)($draftSec, CreateArticleInput::fromValidated([
        'key' => 'main',
        'heading' => 'Main',
    ]), 'actor-1');
    $draftListWrapper = app(CreateBlockAction::class)($draftArt, CreateBlockInput::fromValidated([
        'type' => 'list',
        'key' => 'features',
        'payload' => ['title' => 'Features'],
    ]), 'actor-1');
    /** @var ListBlock $draftList */
    $draftList = $draftListWrapper->listBlock;
    $rootItem = app(CreateListItemAction::class)($draftList, CreateListItemInput::fromValidated(['label' => 'Parent Feature']), 'actor-1');
    app(CreateListItemAction::class)($draftList, CreateListItemInput::fromValidated(['parent_id' => $rootItem->id, 'label' => 'Nested Feature']), 'actor-1');
    app(CreateBlockAction::class)($draftArt, CreateBlockInput::fromValidated([
        'type' => 'badge_note',
        'key' => 'release_tag',
        'payload' => ['badge' => 'v1'],
    ]), 'actor-1');

    $explicitPublishedAt = Carbon::parse('2026-11-23 12:30:00', 'UTC');
    $firstPublished = $promote(PromoteDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'promote-page',
        'published_at' => $explicitPublishedAt,
    ]), 'publisher-1');

    expect($firstPublished->state)->toBe(DocumentState::Published)
        ->and($firstPublished->version)->toBe(1)
        ->and($firstPublished->blueprint_key)->toBe('landing')
        ->and($firstPublished->published_at?->toIso8601String())->toBe($explicitPublishedAt->toIso8601String())
        ->and(Document::query()->find($initialDraft->id))->toBeNull();

    Event::assertDispatched(
        DocumentPublished::class,
        static fn (DocumentPublished $event): bool => $event->publishedDocumentId === $firstPublished->id
            && $event->promotedFromDraftId === $initialDraft->id
            && $event->version === 1
            && $event->publishedAt === $explicitPublishedAt->toIso8601String()
            && $event->actorId === 'publisher-1',
    );

    // Second draft starts from live, modifies colliding keyed sections/articles/blocks, and replaces live atomically.
    Event::fake(cycle4EventClasses());
    $startDraft = app(StartDraftAction::class);
    $promote = app(PromoteDraftAction::class);

    $secondDraft = $startDraft(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'promote-page',
    ]), 'editor-1');

    $secondHero = Section::query()->where('document_id', $secondDraft->id)->where('key', 'hero')->firstOrFail();
    app(UpdateSectionAction::class)($secondHero, UpdateSectionInput::fromValidated(['heading' => 'Updated Live Heading']), 'editor-1');
    $secondArticle = Article::query()->where('section_id', $secondHero->id)->where('key', 'main')->firstOrFail();
    $secondBadgeBlock = Block::query()->where('article_id', $secondArticle->id)->where('key', 'release_tag')->firstOrFail();
    app(UpdateBlockAction::class)($secondBadgeBlock, UpdateBlockInput::fromValidated(['payload' => ['badge' => 'v2']]), 'editor-1');

    $republished = $promote(PromoteDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'promote-page',
    ]), 'publisher-2');

    expect($republished->id)->toBe($firstPublished->id)
        ->and($republished->version)->toBe(2)
        ->and(Document::query()->find($secondDraft->id))->toBeNull();

    $liveHero = Section::query()->where('document_id', $republished->id)->where('key', 'hero')->firstOrFail();
    $liveArticle = Article::query()->where('section_id', $liveHero->id)->where('key', 'main')->firstOrFail();
    $liveListBlock = Block::query()->where('article_id', $liveArticle->id)->where('key', 'features')->firstOrFail()->listBlock;
    $liveBadgeBlock = Block::query()->where('article_id', $liveArticle->id)->where('key', 'release_tag')->firstOrFail();

    expect($liveHero->heading)->toBe('Updated Live Heading')
        ->and(TextBlock::query()->where('block_id', $liveBadgeBlock->id)->value('content'))->toBe('v2');

    $liveItems = ListItem::query()->where('list_block_id', $liveListBlock?->id)->orderBy('id')->get()->keyBy('label');
    $liveRootItem = $liveItems['Parent Feature'] ?? null;
    $liveNestedItem = $liveItems['Nested Feature'] ?? null;
    assert($liveRootItem instanceof ListItem);
    assert($liveNestedItem instanceof ListItem);

    expect($liveItems)->toHaveCount(2)
        ->and($liveRootItem->parent_id)->toBeNull()
        ->and($liveNestedItem->parent_id)->toBe($liveRootItem->id);

    Event::assertDispatched(
        DocumentPublished::class,
        static fn (DocumentPublished $event): bool => $event->publishedDocumentId === $republished->id
            && $event->promotedFromDraftId === $secondDraft->id
            && $event->version === 2
            && $event->actorId === 'publisher-2',
    );

    // Promoting an empty draft over a populated live document removes old sections and increments version.
    $emptyReplacementDraft = Document::factory()->draft()->create([
        'documentable_type' => 'page',
        'documentable_id' => 'promote-page',
        'blueprint_key' => 'landing',
    ]);
    $clearedPublished = $promote(PromoteDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'promote-page',
    ]), 'publisher-3');

    expect($clearedPublished->id)->toBe($republished->id)
        ->and($clearedPublished->version)->toBe(3)
        ->and(Document::query()->find($emptyReplacementDraft->id))->toBeNull()
        ->and(Section::query()->where('document_id', $clearedPublished->id)->count())->toBe(0);
});

it('discards drafts safely via input or Document model without touching published and handles missing or wrong-state conflicts', function (): void {
    allowAllCycle4LifecycleAbilities();
    Event::fake(cycle4EventClasses());

    $discard = app(DiscardDraftAction::class);

    // Discard via input fails when no draft exists.
    expect(fn () => $discard(DiscardDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'no-draft-yet',
    ]), 'actor-1'))->toThrow(StateConflictException::class, 'No active draft document exists');

    $published = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'discard-page',
        'state' => DocumentState::Published,
    ]), 'actor-1');
    $pubSection = app(CreateSectionAction::class)($published, CreateSectionInput::fromValidated([
        'key' => 'hero',
        'heading' => 'Keep Published',
    ]), 'actor-1');

    // Passing a Published Document directly (persisted or detached) must throw StateConflictException::unexpectedState.
    $detachedPublished = Document::factory()->published()->make();
    $detachedPublished->id = 999999;
    expect(fn () => $discard($published, 'actor-1'))
        ->toThrow(StateConflictException::class, 'Expected document state [draft], got [published]')
        ->and(fn () => $discard($detachedPublished, 'actor-1'))
        ->toThrow(StateConflictException::class, 'Expected document state [draft], got [published]');

    // A stale Draft model whose DB row changed to Published concurrently must also fail on locked state check.
    $staleDraft = Document::factory()->draft()->create([
        'documentable_type' => 'page',
        'documentable_id' => 'stale-discard-page',
    ]);
    Document::query()->whereKey($staleDraft->id)->update(['state' => DocumentState::Published->value]);
    expect(fn () => $discard($staleDraft, 'actor-1'))
        ->toThrow(StateConflictException::class, 'Expected document state [draft], got [published]');

    // Discard via DiscardDraftInput when published exists leaves published intact.
    $draftA = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'discard-page',
    ]), 'editor-1');
    $draftSec = Section::query()->where('document_id', $draftA->id)->where('key', 'hero')->firstOrFail();
    app(UpdateSectionAction::class)($draftSec, UpdateSectionInput::fromValidated(['heading' => 'Throw Away']), 'editor-1');

    expect($discard(DiscardDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'discard-page',
    ]), 'editor-1'))->toBeTrue();

    expect(Document::query()->find($draftA->id))->toBeNull()
        ->and(Section::query()->where('document_id', $draftA->id)->count())->toBe(0)
        ->and($published->fresh())->not->toBeNull()
        ->and($pubSection->fresh()?->heading)->toBe('Keep Published');

    Event::assertDispatched(
        DraftDiscarded::class,
        static fn (DraftDiscarded $event): bool => $event->discardedDraftId === $draftA->id
            && $event->publishedDocumentId === $published->id
            && $event->actorId === 'editor-1',
    );

    // Passing an already-deleted Draft model is an idempotent false no-op without dispatching DraftDiscarded.
    Event::fake(cycle4EventClasses());
    $discard = app(DiscardDraftAction::class);

    expect($discard($draftA, 'editor-1'))->toBeFalse();
    Event::assertNotDispatched(DraftDiscarded::class);

    // Discard via Draft model when no published document exists emits publishedDocumentId: null.
    $draftOnly = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'draft-only-discard',
    ]), 'editor-2');

    expect($discard($draftOnly, 'editor-2'))->toBeTrue()
        ->and(Document::query()->find($draftOnly->id))->toBeNull();

    Event::assertDispatched(
        DraftDiscarded::class,
        static fn (DraftDiscarded $event): bool => $event->discardedDraftId === $draftOnly->id
            && $event->publishedDocumentId === null
            && $event->actorId === 'editor-2',
    );
});

it('manages cross-state media retention and post-commit orphan deletion across start, promote, discard, and suppresses rollbacks', function (): void {
    allowAllCycle4LifecycleAbilities();
    Storage::fake('public');

    $upload = app(UploadContentMediaAction::class);
    $mediaA = $upload(UploadContentMediaInput::fromValidated(['source' => cycle4PngBytes(240, 160), 'preset' => 'image']), 'actor-1');
    $mediaB = $upload(UploadContentMediaInput::fromValidated(['source' => cycle4PngBytes(220, 150), 'preset' => 'image']), 'actor-1');
    $mediaC = $upload(UploadContentMediaInput::fromValidated(['source' => cycle4PngBytes(200, 140), 'preset' => 'image']), 'actor-1');
    $mediaD = $upload(UploadContentMediaInput::fromValidated(['source' => cycle4PngBytes(180, 130), 'preset' => 'image']), 'actor-1');

    // Setup published page referencing mediaA (unique to this page) and mediaB (also used elsewhere).
    $otherDoc = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'other-doc',
        'state' => DocumentState::Published,
    ]), 'actor-1');
    $otherSec = app(CreateSectionAction::class)($otherDoc, CreateSectionInput::fromValidated([]), 'actor-1');
    $otherArt = app(CreateArticleAction::class)($otherSec, CreateArticleInput::fromValidated([]), 'actor-1');
    app(CreateBlockAction::class)($otherArt, CreateBlockInput::fromValidated([
        'type' => 'image',
        'payload' => ['media_ref' => $mediaB->mediaRef, 'media_preset' => 'image', 'alt_text' => 'Other'],
    ]), 'actor-1');

    $mainPub = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'media-lifecycle-page',
        'state' => DocumentState::Published,
    ]), 'actor-1');
    $mainSec = app(CreateSectionAction::class)($mainPub, CreateSectionInput::fromValidated(['key' => 'gallery']), 'actor-1');
    $mainArt = app(CreateArticleAction::class)($mainSec, CreateArticleInput::fromValidated(['key' => 'photos']), 'actor-1');
    app(CreateBlockAction::class)($mainArt, CreateBlockInput::fromValidated([
        'type' => 'image',
        'key' => 'img_a',
        'payload' => ['media_ref' => $mediaA->mediaRef, 'media_preset' => 'image', 'alt_text' => 'A'],
    ]), 'actor-1');
    app(CreateBlockAction::class)($mainArt, CreateBlockInput::fromValidated([
        'type' => 'image',
        'key' => 'img_b',
        'payload' => ['media_ref' => $mediaB->mediaRef, 'media_preset' => 'image', 'alt_text' => 'B'],
    ]), 'actor-1');

    $filesBeforeStart = Storage::disk('public')->allFiles();

    // 1. StartDraftAction clones ImageBlocks sharing mediaA/mediaB without writing extra files.
    $draft1 = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'media-lifecycle-page',
    ]), 'actor-1');
    expect(Storage::disk('public')->allFiles())->toBe($filesBeforeStart);

    // Add draft-only mediaC to draft1, then discard draft1 -> mediaC deleted post-commit; mediaA & mediaB retained.
    $draft1Article = Article::query()
        ->whereIn('section_id', Section::query()->where('document_id', $draft1->id)->pluck('id'))
        ->firstOrFail();
    app(CreateBlockAction::class)($draft1Article, CreateBlockInput::fromValidated([
        'type' => 'image',
        'key' => 'img_c',
        'payload' => ['media_ref' => $mediaC->mediaRef, 'media_preset' => 'image', 'alt_text' => 'C'],
    ]), 'actor-1');

    app(DiscardDraftAction::class)(DiscardDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'media-lifecycle-page',
    ]), 'actor-1');

    expect(Storage::disk('public')->exists("{$mediaC->mediaRef}/{$mediaC->width}.webp"))->toBeFalse()
        ->and(Storage::disk('public')->exists("{$mediaA->mediaRef}/{$mediaA->width}.webp"))->toBeTrue()
        ->and(Storage::disk('public')->exists("{$mediaB->mediaRef}/{$mediaB->width}.webp"))->toBeTrue();

    // 2. Start draft2, replace mediaA with mediaD, keep mediaB, and promote:
    // - mediaA (dropped from live and nowhere else) is deleted post-commit
    // - mediaB (still in live & other-doc) is retained
    // - mediaD (newly promoted) is retained
    $draft2 = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'media-lifecycle-page',
    ]), 'actor-1');
    $draft2ImgA = Block::query()
        ->whereIn('article_id', Article::query()->whereIn('section_id', Section::query()->where('document_id', $draft2->id)->pluck('id'))->pluck('id'))
        ->where('key', 'img_a')
        ->firstOrFail();
    app(UpdateBlockAction::class)($draft2ImgA, UpdateBlockInput::fromValidated([
        'payload' => ['media_ref' => $mediaD->mediaRef],
    ]), 'actor-1');

    // Verify rolled-back PromoteDraftAction leaves DB intact, suppresses events, and keeps mediaA on disk!
    $freshMainPub = $mainPub->fresh();
    assert($freshMainPub instanceof Document);
    $versionBeforePromote = $freshMainPub->version;
    Event::fake(cycle4EventClasses());
    try {
        DB::transaction(static function (): void {
            app(PromoteDraftAction::class)(PromoteDraftInput::fromValidated([
                'documentable_type' => 'page',
                'documentable_id' => 'media-lifecycle-page',
            ]), 'actor-1');

            throw new RuntimeException('Abort promote');
        });
    } catch (RuntimeException) {
    }

    expect(Document::query()->find($draft2->id))->not->toBeNull()
        ->and($mainPub->fresh()?->version)->toBe($versionBeforePromote)
        ->and(Storage::disk('public')->exists("{$mediaA->mediaRef}/{$mediaA->width}.webp"))->toBeTrue();
    Event::assertNotDispatched(DocumentPublished::class);

    // Rolled-back DiscardDraftAction also keeps draft2, suppresses DraftDiscarded, and keeps mediaD on disk!
    try {
        DB::transaction(static function () use ($draft2): void {
            app(DiscardDraftAction::class)($draft2, 'actor-1');
            throw new RuntimeException('Abort discard');
        });
    } catch (RuntimeException) {
    }

    expect(Document::query()->find($draft2->id))->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$mediaD->mediaRef}/{$mediaD->width}.webp"))->toBeTrue();
    Event::assertNotDispatched(DraftDiscarded::class);

    // Now commit PromoteDraftAction cleanly.
    $promoted = app(PromoteDraftAction::class)(PromoteDraftInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'media-lifecycle-page',
    ]), 'actor-1');

    expect($promoted->version)->toBe($versionBeforePromote + 1)
        ->and(Storage::disk('public')->exists("{$mediaA->mediaRef}/{$mediaA->width}.webp"))->toBeFalse()
        ->and(Storage::disk('public')->exists("{$mediaB->mediaRef}/{$mediaB->width}.webp"))->toBeTrue()
        ->and(Storage::disk('public')->exists("{$mediaD->mediaRef}/{$mediaD->width}.webp"))->toBeTrue();

    // Rolled-back StartDraftAction suppresses DraftStarted and leaves no draft row.
    try {
        DB::transaction(static function (): void {
            app(StartDraftAction::class)(StartDraftInput::fromValidated([
                'documentable_type' => 'page',
                'documentable_id' => 'media-lifecycle-page',
            ]), 'actor-1');

            throw new RuntimeException('Abort start draft');
        });
    } catch (RuntimeException) {
    }

    expect(Document::query()->forDocumentable('page', 'media-lifecycle-page')->draft()->exists())->toBeFalse();
    Event::assertNotDispatched(DraftStarted::class);
});
