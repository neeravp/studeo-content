<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\Exceptions\ContentMediaException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\MediaReferenceCleanupService;
use Studeo\Content\Services\NullContentMediaResolver;
use Studeo\Content\Services\StudeoImagesMediaResolver;
use Studeo\Images\Images;

function cycle2TestPngBytes(int $width = 120, int $height = 90): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#0f172a'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

beforeEach(function (): void {
    Storage::fake('public');
});

it('provides NullContentMediaResolver as an inert adapter rejecting uploads', function (): void {
    $resolver = new NullContentMediaResolver;

    expect($resolver)->toBeInstanceOf(ContentMediaResolver::class)
        ->and($resolver->resolve('images/abc'))->toBeNull()
        ->and($resolver->resolveMany([['media_ref' => 'images/abc', 'preset' => 'image']]))->toBe([])
        ->and($resolver->requirements())->toBeNull()
        ->and($resolver->requirements('avatar'))->toBeNull();

    $resolver->delete('images/abc');

    expect(fn () => $resolver->store(cycle2TestPngBytes()))
        ->toThrow(ContentMediaException::class, 'disabled');
});

it('stores, resolves in batch, deletes, and maps failures cleanly in StudeoImagesMediaResolver', function (): void {
    $resolver = app(StudeoImagesMediaResolver::class);
    $images = app(Images::class);

    $storedFromBytes = $resolver->store(cycle2TestPngBytes(800, 600));

    expect($storedFromBytes)->toBeInstanceOf(StoredMediaData::class)
        ->and($storedFromBytes->preset)->toBe('image')
        ->and($storedFromBytes->mediaRef)->not->toBe('')
        ->and($storedFromBytes->url)->toContain($storedFromBytes->mediaRef)
        ->and($storedFromBytes->srcset)->toContain("{$storedFromBytes->width}w")
        ->and($storedFromBytes->width)->toBeGreaterThan(0)
        ->and($storedFromBytes->height)->toBeGreaterThan(0)
        ->and($storedFromBytes->mimeType)->toBe('image/webp')
        ->and(Storage::disk('public')->exists("{$storedFromBytes->mediaRef}/{$storedFromBytes->width}.webp"))->toBeTrue();

    $tempPath = tempnam(sys_get_temp_dir(), 'content_img_');
    expect($tempPath)->not->toBeFalse();
    file_put_contents((string) $tempPath, cycle2TestPngBytes(256, 256));

    try {
        $storedAvatar = $resolver->store(new SplFileInfo((string) $tempPath), 'avatar');
    } finally {
        @unlink((string) $tempPath);
    }

    expect($storedAvatar->preset)->toBe('avatar')
        ->and($storedAvatar->width)->toBe(256)
        ->and($storedAvatar->height)->toBe(256)
        ->and($storedAvatar->mimeType)->toBe('image/webp');

    $resolved = $resolver->resolve($storedFromBytes->mediaRef);
    expect($resolved)->toBeInstanceOf(ResolvedMediaData::class)
        ->and($resolved?->mediaRef)->toBe($storedFromBytes->mediaRef)
        ->and($resolved?->preset)->toBe('image')
        ->and($resolved?->url)->toBe($storedFromBytes->url)
        ->and($resolved?->srcset)->toBe($storedFromBytes->srcset)
        ->and($resolved?->width)->toBe($storedFromBytes->width)
        ->and($resolved?->height)->toBeNull()
        ->and($resolved?->mimeType)->toBe('image/webp')
        ->and($resolver->resolve(''))->toBeNull()
        ->and($resolver->resolve('   '))->toBeNull()
        ->and($resolver->resolve('invalid-directory'))->toBeNull()
        ->and($resolver->resolve($storedFromBytes->mediaRef, 'unknown-preset'))->toBeNull();

    $batch = $resolver->resolveMany([
        ['media_ref' => '', 'preset' => null],
        ['media_ref' => 'invalid-directory', 'preset' => 'image'],
        ['media_ref' => $storedFromBytes->mediaRef, 'preset' => null],
        ['media_ref' => $storedFromBytes->mediaRef, 'preset' => 'image'],
        ['media_ref' => $storedAvatar->mediaRef, 'preset' => 'avatar'],
    ]);

    expect(array_keys($batch))->toBe([$storedFromBytes->mediaRef, $storedAvatar->mediaRef])
        ->and($batch[$storedAvatar->mediaRef]->url)->toBe($storedAvatar->url);

    $resolver->delete('');
    $resolver->delete('invalid-directory');
    $resolver->delete($storedFromBytes->mediaRef);
    expect(Storage::disk('public')->exists("{$storedFromBytes->mediaRef}/{$storedFromBytes->width}.webp"))->toBeFalse()
        ->and($images->urls($storedAvatar->mediaRef, 'avatar'))->not->toBeEmpty();

    expect(fn () => $resolver->store(''))->toThrow(ContentMediaException::class, 'Invalid content media source');
    expect(fn () => $resolver->store('not-an-image'))->toThrow(ContentMediaException::class, 'not a valid image');
    expect(fn () => $resolver->store(cycle2TestPngBytes(), 'unknown-preset'))->toThrow(ContentMediaException::class, 'upload failed');

    config()->set('content.media.uploads_enabled', false);
    expect(fn () => $resolver->store(cycle2TestPngBytes()))->toThrow(ContentMediaException::class, 'disabled');
});

it('resolves per-preset media upload requirements from studeo/images configuration', function (): void {
    $resolver = app(StudeoImagesMediaResolver::class);
    $contract = app(ContentMediaResolver::class);
    $expectedDefaultAccept = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    $defaultRequirements = $resolver->requirements();
    $blankPresetRequirements = $resolver->requirements('   ');
    $avatarRequirements = $contract->requirements('avatar');
    $bannerRequirements = $resolver->requirements('banner');

    expect($defaultRequirements)->toBeInstanceOf(MediaRequirementsData::class)
        ->and($defaultRequirements?->maxBytes)->toBe(10 * 1024 * 1024)
        ->and($defaultRequirements?->accept)->toBe($expectedDefaultAccept)
        ->and($blankPresetRequirements?->toArray())->toBe($defaultRequirements?->toArray())
        ->and($avatarRequirements?->maxBytes)->toBe(5 * 1024 * 1024)
        ->and($avatarRequirements?->accept)->toBe($expectedDefaultAccept)
        ->and($bannerRequirements?->maxBytes)->toBe(20 * 1024 * 1024)
        ->and($bannerRequirements?->accept)->toBe($expectedDefaultAccept)
        ->and($resolver->requirements('unknown-preset'))->toBeNull();

    config()->set('content.media.default_preset', 'banner');
    $overriddenDefault = $resolver->requirements();
    expect($overriddenDefault?->maxBytes)->toBe(20 * 1024 * 1024)
        ->and($overriddenDefault?->accept)->toBe($expectedDefaultAccept);

    config()->set('images.presets.editorial', [
        'ratio' => null,
        'widths' => [640],
        'quality' => 80,
        'max_bytes' => 2 * 1024 * 1024,
        'accept' => ['JPG', 'jpeg', ' png ', 'image/webp', '', 'bmp'],
    ]);

    $editorial = $resolver->requirements('editorial');
    expect($editorial?->maxBytes)->toBe(2 * 1024 * 1024)
        ->and($editorial?->accept)->toBe(['image/jpeg', 'image/png', 'image/webp', 'image/bmp']);
});

it('snapshots media references safely and enforces cross-state reference cleanup post-commit', function (): void {
    $resolver = app(StudeoImagesMediaResolver::class);
    $cleanup = app(MediaReferenceCleanupService::class);

    $sharedStored = $resolver->store(cycle2TestPngBytes(320, 240));
    $draftOnlyStored = $resolver->store(cycle2TestPngBytes(200, 150), 'avatar');

    $publishedDoc = Document::factory()->published()->create(['documentable_type' => 'page', 'documentable_id' => 'about']);
    $publishedSection = Section::factory()->create(['document_id' => $publishedDoc->id]);
    $publishedArticle = Article::factory()->create(['section_id' => $publishedSection->id]);
    $publishedBlock = Block::factory()->ofType('image')->create(['article_id' => $publishedArticle->id]);
    $publishedImage = ImageBlock::factory()->create([
        'block_id' => $publishedBlock->id,
        'media_ref' => $sharedStored->mediaRef,
        'media_preset' => 'image',
    ]);

    $emptyBlock = Block::factory()->ofType('image')->create(['article_id' => $publishedArticle->id]);
    ImageBlock::factory()->emptySlot()->create(['block_id' => $emptyBlock->id]);

    $draftDoc = Document::factory()->draft()->create(['documentable_type' => 'page', 'documentable_id' => 'about']);
    $draftSection = Section::factory()->create(['document_id' => $draftDoc->id]);
    $draftArticle = Article::factory()->create(['section_id' => $draftSection->id]);
    $draftSharedBlock = Block::factory()->ofType('image')->create(['article_id' => $draftArticle->id]);
    $draftSharedImage = ImageBlock::factory()->create([
        'block_id' => $draftSharedBlock->id,
        'media_ref' => $sharedStored->mediaRef,
        'media_preset' => 'image',
    ]);
    $draftOnlyBlock = Block::factory()->ofType('image')->create(['article_id' => $draftArticle->id]);
    $draftOnlyImage = ImageBlock::factory()->create([
        'block_id' => $draftOnlyBlock->id,
        'media_ref' => $draftOnlyStored->mediaRef,
        'media_preset' => 'avatar',
    ]);

    expect($cleanup->snapshotForDocument($publishedDoc->id))->toBe([
        ['media_ref' => $sharedStored->mediaRef, 'media_preset' => 'image'],
    ])
        ->and($cleanup->snapshotForSection($draftSection->id))->toHaveCount(2)
        ->and($cleanup->snapshotForArticle($publishedArticle->id))->toBe([
            ['media_ref' => $sharedStored->mediaRef, 'media_preset' => 'image'],
        ])
        ->and($cleanup->snapshotForBlock($emptyBlock->id))->toBe([])
        ->and($cleanup->snapshotReference(null, null))->toBe([])
        ->and($cleanup->snapshotReference('   ', null))->toBe([]);

    // Rollback must suppress post-commit deletion even when the row was deleted inside the aborted transaction.
    try {
        DB::transaction(function () use ($cleanup, $draftOnlyImage, $draftOnlyStored): void {
            $snapshot = $cleanup->snapshotReference($draftOnlyStored->mediaRef, 'avatar');
            $draftOnlyImage->delete();
            $cleanup->scheduleCleanup($snapshot);

            throw new RuntimeException('Abort transaction');
        });
    } catch (RuntimeException) {
    }

    $reloadedDraftOnlyImage = ImageBlock::query()->find($draftOnlyImage->id);
    expect($reloadedDraftOnlyImage)->not->toBeNull()
        ->and(Storage::disk('public')->exists("{$draftOnlyStored->mediaRef}/{$draftOnlyStored->width}.webp"))->toBeTrue();

    // Deleting draft shared reference while published still points to it MUST keep stored asset on disk.
    DB::transaction(static function () use ($cleanup, $draftSharedImage, $sharedStored): void {
        $snapshot = $cleanup->snapshotReference($sharedStored->mediaRef, 'image');
        $draftSharedImage->delete();
        $cleanup->scheduleCleanup($snapshot);
    });

    expect(Storage::disk('public')->exists("{$sharedStored->mediaRef}/{$sharedStored->width}.webp"))->toBeTrue();

    // Re-attach draft reference and delete published reference: draft still holds it, so asset MUST stay.
    $draftSharedImage2 = ImageBlock::factory()->create([
        'block_id' => Block::factory()->ofType('image')->create(['article_id' => $draftArticle->id])->id,
        'media_ref' => $sharedStored->mediaRef,
        'media_preset' => 'image',
    ]);

    DB::transaction(static function () use ($cleanup, $publishedImage, $sharedStored): void {
        $snapshot = $cleanup->snapshotReference($sharedStored->mediaRef, 'image');
        $publishedImage->delete();
        $cleanup->scheduleCleanup($snapshot);
    });

    expect(Storage::disk('public')->exists("{$sharedStored->mediaRef}/{$sharedStored->width}.webp"))->toBeTrue();

    // Deleting remaining references triggers post-commit deletion via ContentMediaResolver::delete().
    $spyResolver = new class($resolver) implements ContentMediaResolver
    {
        /**
         * @var list<array{media_ref: string, preset: string|null}>
         */
        public array $deletedRefs = [];

        public function __construct(
            private readonly StudeoImagesMediaResolver $inner,
        ) {}

        public function resolve(string $mediaRef, ?string $preset = null): ?ResolvedMediaData
        {
            return $this->inner->resolve($mediaRef, $preset);
        }

        public function resolveMany(array $references): array
        {
            return $this->inner->resolveMany($references);
        }

        public function store(string|SplFileInfo $source, ?string $preset = null): StoredMediaData
        {
            return $this->inner->store($source, $preset);
        }

        public function delete(string $mediaRef, ?string $preset = null): void
        {
            $this->deletedRefs[] = ['media_ref' => $mediaRef, 'preset' => $preset];
            $this->inner->delete($mediaRef, $preset);
        }

        public function requirements(?string $preset = null): ?MediaRequirementsData
        {
            return $this->inner->requirements($preset);
        }
    };

    $spyCleanup = new MediaReferenceCleanupService($spyResolver);
    DB::transaction(static function () use ($spyCleanup, $draftDoc, $draftSharedImage2, $reloadedDraftOnlyImage): void {
        $snapshot = $spyCleanup->snapshotForDocument($draftDoc->id);
        $draftSharedImage2->delete();
        $reloadedDraftOnlyImage?->delete();
        $spyCleanup->scheduleCleanup($snapshot);
    });

    expect($spyResolver->deletedRefs)->toHaveCount(2)
        ->and(Storage::disk('public')->exists("{$sharedStored->mediaRef}/{$sharedStored->width}.webp"))->toBeFalse()
        ->and(Storage::disk('public')->exists("{$draftOnlyStored->mediaRef}/{$draftOnlyStored->width}.webp"))->toBeFalse();
});
