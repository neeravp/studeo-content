<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Studeo\Content\Actions\CreateArticleAction;
use Studeo\Content\Actions\CreateBlockAction;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\CreateListItemAction;
use Studeo\Content\Actions\CreateSectionAction;
use Studeo\Content\Actions\DeleteArticleAction;
use Studeo\Content\Actions\DeleteBlockAction;
use Studeo\Content\Actions\DeleteDocumentAction;
use Studeo\Content\Actions\DeleteListItemAction;
use Studeo\Content\Actions\DeleteSectionAction;
use Studeo\Content\Actions\ReorderArticlesAction;
use Studeo\Content\Actions\ReorderBlocksAction;
use Studeo\Content\Actions\ReorderListItemsAction;
use Studeo\Content\Actions\ReorderSectionsAction;
use Studeo\Content\Actions\UpdateArticleAction;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Actions\UpdateListItemAction;
use Studeo\Content\Actions\UpdateSectionAction;
use Studeo\Content\Actions\UploadContentMediaAction;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Data\CreateSectionInput;
use Studeo\Content\Data\ReorderArticlesInput;
use Studeo\Content\Data\ReorderBlocksInput;
use Studeo\Content\Data\ReorderListItemsInput;
use Studeo\Content\Data\ReorderSectionsInput;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\Data\UpdateArticleInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Data\UpdateListItemInput;
use Studeo\Content\Data\UpdateSectionInput;
use Studeo\Content\Data\UploadContentMediaInput;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Events\ArticleCreated;
use Studeo\Content\Events\ArticleDeleted;
use Studeo\Content\Events\ArticlesReordered;
use Studeo\Content\Events\ArticleUpdated;
use Studeo\Content\Events\BlockCreated;
use Studeo\Content\Events\BlockDeleted;
use Studeo\Content\Events\BlocksReordered;
use Studeo\Content\Events\BlockUpdated;
use Studeo\Content\Events\ContentMediaUploaded;
use Studeo\Content\Events\DocumentCreated;
use Studeo\Content\Events\DocumentDeleted;
use Studeo\Content\Events\ListItemCreated;
use Studeo\Content\Events\ListItemDeleted;
use Studeo\Content\Events\ListItemsReordered;
use Studeo\Content\Events\ListItemUpdated;
use Studeo\Content\Events\SectionCreated;
use Studeo\Content\Events\SectionDeleted;
use Studeo\Content\Events\SectionsReordered;
use Studeo\Content\Events\SectionUpdated;
use Studeo\Content\Exceptions\ContentMediaException;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\BlockTypeRegistry;

/**
 * @return list<class-string>
 */
function cycle3EventClasses(): array
{
    return [
        DocumentCreated::class,
        DocumentDeleted::class,
        SectionCreated::class,
        SectionUpdated::class,
        SectionsReordered::class,
        SectionDeleted::class,
        ArticleCreated::class,
        ArticleUpdated::class,
        ArticlesReordered::class,
        ArticleDeleted::class,
        BlockCreated::class,
        BlockUpdated::class,
        BlocksReordered::class,
        BlockDeleted::class,
        ListItemCreated::class,
        ListItemUpdated::class,
        ListItemsReordered::class,
        ListItemDeleted::class,
        ContentMediaUploaded::class,
    ];
}

function cycle3PngBytes(int $width = 160, int $height = 120): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#1e293b'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

function allowAllCycle3EventTests(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

it('declares every Cycle 3 Event class as final readonly with scalar, array, or enum properties only', function (): void {
    foreach (cycle3EventClasses() as $eventClass) {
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

it('dispatches all 19 Cycle 3 domain events post-commit and suppresses rollbacks and idempotent no-ops', function (): void {
    allowAllCycle3EventTests();
    Storage::fake('public');

    Event::fake(cycle3EventClasses());

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'events-page',
        'state' => DocumentState::Published,
    ]), 'actor-1');

    $s1 = app(CreateSectionAction::class)($document, CreateSectionInput::fromValidated(['heading' => 'S1']), 'actor-1');
    $s2 = app(CreateSectionAction::class)($document, CreateSectionInput::fromValidated(['heading' => 'S2']), 'actor-1');
    app(UpdateSectionAction::class)($s1, UpdateSectionInput::fromValidated(['heading' => 'S1 Updated']), 'actor-1');
    app(ReorderSectionsAction::class)($document, ReorderSectionsInput::fromValidated(['section_ids' => [$s2->id, $s1->id]]), 'actor-1');

    $a1 = app(CreateArticleAction::class)($s1, CreateArticleInput::fromValidated(['heading' => 'A1']), 'actor-1');
    $a2 = app(CreateArticleAction::class)($s1, CreateArticleInput::fromValidated(['heading' => 'A2']), 'actor-1');
    app(UpdateArticleAction::class)($a1, UpdateArticleInput::fromValidated(['heading' => 'A1 Updated']), 'actor-1');
    app(ReorderArticlesAction::class)($s1, ReorderArticlesInput::fromValidated(['article_ids' => [$a2->id, $a1->id]]), 'actor-1');

    $b1 = app(CreateBlockAction::class)($a1, CreateBlockInput::fromValidated(['type' => 'text', 'payload' => ['content' => 'Hello']]), 'actor-1');
    $listBlockWrapper = app(CreateBlockAction::class)($a1, CreateBlockInput::fromValidated(['type' => 'list', 'payload' => ['title' => 'Items']]), 'actor-1');
    app(UpdateBlockAction::class)($b1, UpdateBlockInput::fromValidated(['payload' => ['content' => 'Updated']]), 'actor-1');
    app(ReorderBlocksAction::class)($a1, ReorderBlocksInput::fromValidated(['slot' => 'default', 'block_ids' => [$listBlockWrapper->id, $b1->id]]), 'actor-1');

    $listBlock = $listBlockWrapper->listBlock;
    expect($listBlock)->not->toBeNull();
    /** @var ListBlock $listBlock */
    $item1 = app(CreateListItemAction::class)($listBlock, CreateListItemInput::fromValidated(['label' => 'One']), 'actor-1');
    $item2 = app(CreateListItemAction::class)($listBlock, CreateListItemInput::fromValidated(['label' => 'Two']), 'actor-1');
    app(UpdateListItemAction::class)($item1, UpdateListItemInput::fromValidated(['label' => 'One Edited']), 'actor-1');
    app(ReorderListItemsAction::class)($listBlock, ReorderListItemsInput::fromValidated(['item_ids' => [$item2->id, $item1->id]]), 'actor-1');

    app(UploadContentMediaAction::class)(UploadContentMediaInput::fromValidated([
        'source' => cycle3PngBytes(),
        'preset' => 'image',
    ]), 'actor-1');

    app(DeleteListItemAction::class)($item1, 'actor-1');
    app(DeleteBlockAction::class)($b1, 'actor-1');
    app(DeleteArticleAction::class)($a2, 'actor-1');
    app(DeleteSectionAction::class)($s2, 'actor-1');
    app(DeleteDocumentAction::class)($document, 'actor-1');

    foreach (cycle3EventClasses() as $eventClass) {
        Event::assertDispatched($eventClass);
    }

    // Now test transaction rollback suppression + idempotent no-op suppression.
    $freshDoc = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'noop-page',
    ]), 'actor-1');
    $freshSection = app(CreateSectionAction::class)($freshDoc, CreateSectionInput::fromValidated(['heading' => 'Keep']), 'actor-1');
    $freshArticle = app(CreateArticleAction::class)($freshSection, CreateArticleInput::fromValidated(['heading' => 'Keep A']), 'actor-1');

    config()->set('content.embeds.enabled', true);
    app()->bind(EmbedResolver::class, static fn (): EmbedResolver => new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            return $params;
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return [];
        }
    });
    app()->forgetInstance(BlockTypeRegistry::class);

    $freshEmbed = app(CreateBlockAction::class)($freshArticle, CreateBlockInput::fromValidated([
        'type' => 'embed',
        'payload' => ['provider' => 'youtube', 'reference' => 'vid1', 'params' => ['z' => 1, 'a' => 2]],
    ]), 'actor-1');
    $freshList = app(CreateBlockAction::class)($freshArticle, CreateBlockInput::fromValidated([
        'type' => 'list',
        'payload' => ['title' => 'L'],
    ]), 'actor-1');
    /** @var ListBlock $freshListModel */
    $freshListModel = $freshList->listBlock;
    $freshItem = app(CreateListItemAction::class)($freshListModel, CreateListItemInput::fromValidated(['label' => 'Same']), 'actor-1');

    $versionBeforeNoOps = $freshDoc->fresh()?->version;

    Event::fake(cycle3EventClasses());

    // Rolled-back transaction suppresses every event and reverts all DB writes.
    try {
        DB::transaction(function () use ($freshDoc, $freshSection, $freshArticle, $freshEmbed): void {
            app(CreateSectionAction::class)($freshDoc, CreateSectionInput::fromValidated(['heading' => 'Rolled back']), 'actor-1');
            app(UpdateSectionAction::class)($freshSection, UpdateSectionInput::fromValidated(['heading' => 'Rolled back update']), 'actor-1');
            app(DeleteBlockAction::class)($freshEmbed, 'actor-1');
            app(DeleteArticleAction::class)($freshArticle, 'actor-1');

            throw new RuntimeException('Force rollback');
        });
    } catch (RuntimeException) {
    }

    expect(Section::query()->find($freshSection->id)?->heading)->toBe('Keep')
        ->and(Block::query()->find($freshEmbed->id))->not->toBeNull()
        ->and($freshDoc->fresh()?->version)->toBe($versionBeforeNoOps);

    // Idempotent no-op updates & reorders suppress events and version increments.
    app(UpdateSectionAction::class)($freshSection->refresh(), UpdateSectionInput::fromValidated(['heading' => 'Keep']), 'actor-1');
    app(UpdateSectionAction::class)($freshSection->refresh(), UpdateSectionInput::fromValidated([]), 'actor-1');
    app(UpdateArticleAction::class)($freshArticle->refresh(), UpdateArticleInput::fromValidated(['heading' => 'Keep A']), 'actor-1');
    app(UpdateBlockAction::class)($freshEmbed->refresh(), UpdateBlockInput::fromValidated([
        'payload' => ['params' => ['a' => 2, 'z' => 1]],
    ]), 'actor-1');
    app(UpdateListItemAction::class)($freshItem->refresh(), UpdateListItemInput::fromValidated(['label' => 'Same', 'parent_id' => null]), 'actor-1');
    app(ReorderSectionsAction::class)($freshDoc->refresh(), ReorderSectionsInput::fromValidated(['section_ids' => [$freshSection->id]]), 'actor-1');
    app(ReorderArticlesAction::class)($freshSection->refresh(), ReorderArticlesInput::fromValidated(['article_ids' => [$freshArticle->id]]), 'actor-1');
    app(ReorderBlocksAction::class)($freshArticle->refresh(), ReorderBlocksInput::fromValidated(['slot' => 'default', 'block_ids' => [$freshEmbed->id, $freshList->id]]), 'actor-1');
    app(ReorderListItemsAction::class)($freshListModel, ReorderListItemsInput::fromValidated(['item_ids' => [$freshItem->id]]), 'actor-1');

    expect($freshDoc->fresh()?->version)->toBe($versionBeforeNoOps);

    foreach (cycle3EventClasses() as $eventClass) {
        Event::assertNotDispatched($eventClass);
    }
});

it('uploads content media and executes cross-state reference-safe cleanup across block, article, section, and document actions', function (): void {
    Storage::fake('public');

    // Fails closed without MediaUpload ability.
    expect(fn () => app(UploadContentMediaAction::class)(UploadContentMediaInput::fromValidated([
        'source' => cycle3PngBytes(),
    ]), 'actor-1'))->toThrow(AuthorizationException::class);

    allowAllCycle3EventTests();
    Event::fake([ContentMediaUploaded::class]);

    $upload = app(UploadContentMediaAction::class);

    config()->set('content.media.uploads_enabled', false);
    expect(fn () => $upload(UploadContentMediaInput::fromValidated(['source' => cycle3PngBytes()]), 'actor-1'))
        ->toThrow(ContentMediaException::class, 'disabled');

    config()->set('content.media.uploads_enabled', true);
    $sharedMedia = $upload(UploadContentMediaInput::fromValidated([
        'source' => cycle3PngBytes(320, 240),
        'preset' => 'image',
    ]), 'actor-1');
    $replacementMedia = $upload(UploadContentMediaInput::fromValidated([
        'source' => cycle3PngBytes(240, 180),
        'preset' => 'image',
    ]), 'actor-1');
    $draftOnlyMedia = $upload(UploadContentMediaInput::fromValidated([
        'source' => cycle3PngBytes(200, 150),
        'preset' => 'avatar',
    ]), 'actor-1');

    expect($sharedMedia)->toBeInstanceOf(StoredMediaData::class)
        ->and(Storage::disk('public')->exists("{$sharedMedia->mediaRef}/{$sharedMedia->width}.webp"))->toBeTrue();
    Event::assertDispatched(ContentMediaUploaded::class, 3);

    $createDoc = app(CreateDocumentAction::class);
    $createSection = app(CreateSectionAction::class);
    $createArticle = app(CreateArticleAction::class);
    $createBlock = app(CreateBlockAction::class);
    $updateBlock = app(UpdateBlockAction::class);
    $deleteBlock = app(DeleteBlockAction::class);
    $deleteSection = app(DeleteSectionAction::class);
    $deleteDoc = app(DeleteDocumentAction::class);

    $publishedDoc = $createDoc(CreateDocumentInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => 'media-page', 'state' => 'published']), 'actor-1');
    $pubSection = $createSection($publishedDoc, CreateSectionInput::fromValidated([]), 'actor-1');
    $pubArticle = $createArticle($pubSection, CreateArticleInput::fromValidated([]), 'actor-1');
    $pubImageBlock = $createBlock($pubArticle, CreateBlockInput::fromValidated([
        'type' => 'image',
        'payload' => ['media_ref' => $sharedMedia->mediaRef, 'media_preset' => 'image', 'alt_text' => 'Shared'],
    ]), 'actor-1');

    $draftDoc = $createDoc(CreateDocumentInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => 'media-page', 'state' => 'draft']), 'actor-1');
    $draftSection = $createSection($draftDoc, CreateSectionInput::fromValidated([]), 'actor-1');
    $draftArticle = $createArticle($draftSection, CreateArticleInput::fromValidated([]), 'actor-1');
    $draftSharedBlock = $createBlock($draftArticle, CreateBlockInput::fromValidated([
        'type' => 'image',
        'payload' => ['media_ref' => $sharedMedia->mediaRef, 'media_preset' => 'image', 'alt_text' => 'Draft Shared'],
    ]), 'actor-1');
    $draftOnlyBlock = $createBlock($draftArticle, CreateBlockInput::fromValidated([
        'type' => 'image',
        'payload' => ['media_ref' => $draftOnlyMedia->mediaRef, 'media_preset' => 'avatar', 'alt_text' => 'Draft Only'],
    ]), 'actor-1');

    // Updating only alt_text keeps sharedMedia on disk.
    $updateBlock($pubImageBlock, UpdateBlockInput::fromValidated(['payload' => ['alt_text' => 'Shared Alt Updated']]), 'actor-1');
    expect(Storage::disk('public')->exists("{$sharedMedia->mediaRef}/{$sharedMedia->width}.webp"))->toBeTrue();

    // Replacing sharedMedia in draft with replacementMedia keeps sharedMedia on disk because published still uses it.
    $updateBlock($draftSharedBlock, UpdateBlockInput::fromValidated(['payload' => ['media_ref' => $replacementMedia->mediaRef]]), 'actor-1');
    expect(Storage::disk('public')->exists("{$sharedMedia->mediaRef}/{$sharedMedia->width}.webp"))->toBeTrue()
        ->and(Storage::disk('public')->exists("{$replacementMedia->mediaRef}/{$replacementMedia->width}.webp"))->toBeTrue();

    // Replacing replacementMedia in draft (no published ref) deletes replacementMedia post-commit.
    $updateBlock($draftSharedBlock->refresh(), UpdateBlockInput::fromValidated(['payload' => ['media_ref' => null]]), 'actor-1');
    expect(Storage::disk('public')->exists("{$replacementMedia->mediaRef}/{$replacementMedia->width}.webp"))->toBeFalse();

    // Rolled-back DeleteBlockAction on published block MUST keep sharedMedia on disk.
    try {
        DB::transaction(static function () use ($deleteBlock, $pubImageBlock): void {
            $deleteBlock($pubImageBlock, 'actor-1');
            throw new RuntimeException('Abort delete');
        });
    } catch (RuntimeException) {
    }
    expect(ImageBlock::query()->where('block_id', $pubImageBlock->id)->exists())->toBeTrue()
        ->and(Storage::disk('public')->exists("{$sharedMedia->mediaRef}/{$sharedMedia->width}.webp"))->toBeTrue();

    // Deleting draft section deletes draftOnlyMedia post-commit while published keeps sharedMedia.
    $deleteSection($draftSection, 'actor-1');
    expect(Storage::disk('public')->exists("{$draftOnlyMedia->mediaRef}/{$draftOnlyMedia->width}.webp"))->toBeFalse()
        ->and(Storage::disk('public')->exists("{$sharedMedia->mediaRef}/{$sharedMedia->width}.webp"))->toBeTrue();

    // Deleting published document removes final reference to sharedMedia and deletes it post-commit.
    $deleteDoc($publishedDoc, 'actor-1');
    expect(Storage::disk('public')->exists("{$sharedMedia->mediaRef}/{$sharedMedia->width}.webp"))->toBeFalse();
});
