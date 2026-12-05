<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\CtaBlock;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\EmbedBlock;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Support\Tables;

it('creates all 10 content tables', function (): void {
    foreach (Tables::KEYS as $key) {
        expect(Schema::hasTable(Tables::name($key)))->toBeTrue("Missing table for key [{$key}]");
    }
});

it('persists all 10 models via factories with opaque scalar identities, casts, relations, and scopes', function (): void {
    $pageUuid = Str::uuid()->toString();
    $postUlid = (string) Str::ulid();

    $publishedDoc = Document::factory()->forDocumentable('page', $pageUuid)->withBlueprint('landing')->create();
    $draftDoc = Document::factory()->draft()->forDocumentable('page', $pageUuid)->withBlueprint('landing')->create();
    $ulidDoc = Document::factory()->forDocumentable('post', $postUlid)->create();

    $hiddenSection = Section::factory()->for($publishedDoc)->hidden()->create(['key' => 'hidden', 'position' => 1]);
    $heroSection = Section::factory()->for($publishedDoc)->keyed('hero')->create(['position' => 0]);

    $hiddenArticle = Article::factory()->for($heroSection)->hidden()->create(['key' => 'hidden_card', 'position' => 1]);
    $introArticle = Article::factory()->for($heroSection)->keyed('intro')->create(['position' => 0, 'layout' => 'split']);

    $textPlacement = Block::factory()->for($introArticle)->ofType('text')->keyed('headline')->inSlot('default')->create(['position' => 0]);
    $listPlacement = Block::factory()->for($introArticle)->ofType('list')->keyed('features')->inSlot('col_1')->create(['position' => 0]);
    $imagePlacement = Block::factory()->for($introArticle)->ofType('image')->keyed('cover')->inSlot('media')->create(['position' => 0]);
    $ctaPlacement = Block::factory()->for($introArticle)->ofType('cta')->keyed('primary_cta')->inSlot('default')->create(['position' => 1]);
    $embedPlacement = Block::factory()->for($introArticle)->ofType('embed')->keyed('video')->inSlot('col_2')->hidden()->create(['position' => 0]);

    $textBlock = TextBlock::factory()->for($textPlacement)->markdown()->create();
    $listBlock = ListBlock::factory()->for($listPlacement)->create(['variant' => 'cards']);
    $rootItem = ListItem::factory()->for($listBlock)->create(['position' => 0, 'label' => 'Fast']);
    $childItem = ListItem::factory()->for($listBlock)->childOf($rootItem)->create(['position' => 0, 'label' => 'Sub-item']);
    $imageBlock = ImageBlock::factory()->for($imagePlacement)->withFocalPoint(25.5, 75.0)->lightbox()->create();
    $emptyImagePlacement = Block::factory()->for($introArticle)->ofType('image')->inSlot('media')->create(['position' => 1]);
    $emptyImageBlock = ImageBlock::factory()->for($emptyImagePlacement)->emptySlot()->create();
    $ctaBlock = CtaBlock::factory()->for($ctaPlacement)->blankTarget()->create();
    $embedBlock = EmbedBlock::factory()->for($embedPlacement)->create(['provider' => 'youtube', 'params' => ['autoplay' => false]]);
    $nullParamsPlacement = Block::factory()->for($introArticle)->ofType('embed')->inSlot('col_2')->create(['position' => 1]);
    $nullParamsEmbed = EmbedBlock::factory()->for($nullParamsPlacement)->create(['params' => null]);

    expect($publishedDoc->getTable())->toBe(Tables::name('documents'))
        ->and($heroSection->getTable())->toBe(Tables::name('sections'))
        ->and($introArticle->getTable())->toBe(Tables::name('articles'))
        ->and($textPlacement->getTable())->toBe(Tables::name('blocks'))
        ->and($textBlock->getTable())->toBe(Tables::name('text_blocks'))
        ->and($listBlock->getTable())->toBe(Tables::name('list_blocks'))
        ->and($rootItem->getTable())->toBe(Tables::name('list_items'))
        ->and($imageBlock->getTable())->toBe(Tables::name('image_blocks'))
        ->and($ctaBlock->getTable())->toBe(Tables::name('cta_blocks'))
        ->and($embedBlock->getTable())->toBe(Tables::name('embed_blocks'));

    $publishedDoc->refresh();
    $draftDoc->refresh();
    $imageBlock->refresh();
    $emptyImageBlock->refresh();
    $embedBlock->refresh();
    $nullParamsEmbed->refresh();

    expect($publishedDoc->state)->toBe(DocumentState::Published)
        ->and($publishedDoc->isPublished())->toBeTrue()
        ->and($publishedDoc->isDraft())->toBeFalse()
        ->and($publishedDoc->version)->toBe(1)
        ->and($publishedDoc->published_at)->toBeInstanceOf(Carbon::class)
        ->and((new Document)->documentable())->toBeInstanceOf(MorphTo::class)
        ->and($draftDoc->state)->toBe(DocumentState::Draft)
        ->and($draftDoc->isDraft())->toBeTrue()
        ->and($draftDoc->isPublished())->toBeFalse()
        ->and($draftDoc->published_at)->toBeNull()
        ->and($textBlock->format)->toBe(TextFormat::Markdown)
        ->and($ctaBlock->target)->toBe(CtaTarget::Blank)
        ->and($imageBlock->focal_x)->toBeFloat()->toBe(25.5)
        ->and($imageBlock->focal_y)->toBeFloat()->toBe(75.0)
        ->and($imageBlock->lightbox)->toBeTrue()
        ->and($emptyImageBlock->media_ref)->toBeNull()
        ->and($emptyImageBlock->focal_x)->toBeNull()
        ->and($emptyImageBlock->focal_y)->toBeNull()
        ->and($embedBlock->params)->toBe(['autoplay' => false])
        ->and($nullParamsEmbed->params)->toBeNull();

    expect($publishedDoc->sections->pluck('id')->all())->toEqualCanonicalizing([$heroSection->id, $hiddenSection->id])
        ->and($heroSection->document->is($publishedDoc))->toBeTrue()
        ->and($heroSection->articles->pluck('id')->all())->toEqualCanonicalizing([$introArticle->id, $hiddenArticle->id])
        ->and($introArticle->section->is($heroSection))->toBeTrue()
        ->and($introArticle->blocks->count())->toBe(7)
        ->and($textPlacement->article->is($introArticle))->toBeTrue()
        ->and($textPlacement->textBlock?->is($textBlock))->toBeTrue()
        ->and($listPlacement->listBlock?->is($listBlock))->toBeTrue()
        ->and($imagePlacement->imageBlock?->is($imageBlock))->toBeTrue()
        ->and($ctaPlacement->ctaBlock?->is($ctaBlock))->toBeTrue()
        ->and($embedPlacement->embedBlock?->is($embedBlock))->toBeTrue()
        ->and($textBlock->block->is($textPlacement))->toBeTrue()
        ->and($listBlock->block->is($listPlacement))->toBeTrue()
        ->and($listBlock->items->pluck('id')->all())->toEqualCanonicalizing([$rootItem->id, $childItem->id])
        ->and($childItem->listBlock->is($listBlock))->toBeTrue()
        ->and($childItem->parent?->is($rootItem))->toBeTrue()
        ->and($rootItem->children->pluck('id')->all())->toBe([$childItem->id])
        ->and($imageBlock->block->is($imagePlacement))->toBeTrue()
        ->and($ctaBlock->block->is($ctaPlacement))->toBeTrue()
        ->and($embedBlock->block->is($embedPlacement))->toBeTrue();

    expect(Document::query()->published()->pluck('id')->all())->toEqualCanonicalizing([$publishedDoc->id, $ulidDoc->id])
        ->and(Document::query()->draft()->pluck('id')->all())->toBe([$draftDoc->id])
        ->and(Document::query()->forDocumentable('page', $pageUuid)->pluck('id')->all())->toEqualCanonicalizing([$publishedDoc->id, $draftDoc->id])
        ->and($publishedDoc->sections()->ordered()->pluck('id')->all())->toBe([$heroSection->id, $hiddenSection->id])
        ->and($publishedDoc->sections()->visible()->pluck('id')->all())->toBe([$heroSection->id])
        ->and($heroSection->articles()->ordered()->pluck('id')->all())->toBe([$introArticle->id, $hiddenArticle->id])
        ->and($heroSection->articles()->visible()->pluck('id')->all())->toBe([$introArticle->id])
        ->and($introArticle->blocks()->inSlot('default')->ordered()->pluck('id')->all())->toBe([$textPlacement->id, $ctaPlacement->id])
        ->and($introArticle->blocks()->inSlot('col_2')->visible()->pluck('id')->all())->toBe([$nullParamsPlacement->id])
        ->and($listBlock->items()->roots()->ordered()->pluck('id')->all())->toBe([$rootItem->id]);

    contentDatabaseHas(Tables::name('documents'), ['id' => $ulidDoc->id, 'documentable_id' => $postUlid]);
});

it('enforces scoped unique keys, allows multiple null keys, and enforces 1:1 typed block ownership', function (): void {
    $docA = Document::factory()->forDocumentable('page', '100')->published()->create();
    $docA_draft = Document::factory()->forDocumentable('page', '100')->draft()->create();
    $docB = Document::factory()->forDocumentable('page', '200')->published()->create();

    expect($docA->id)->not->toBe($docA_draft->id);

    expect(fn () => DB::transaction(static fn () => Document::factory()->forDocumentable('page', '100')->published()->create()))
        ->toThrow(QueryException::class);

    $secNull1 = Section::factory()->for($docA)->create(['key' => null, 'position' => 0]);
    $secNull2 = Section::factory()->for($docA)->create(['key' => null, 'position' => 1]);
    $secKeyed = Section::factory()->for($docA)->keyed('hero')->create(['position' => 2]);
    $secOtherDocSameKey = Section::factory()->for($docB)->keyed('hero')->create(['position' => 0]);

    expect($secNull1->id)->not->toBe($secNull2->id)
        ->and($secOtherDocSameKey->key)->toBe('hero');

    expect(fn () => DB::transaction(static fn () => Section::factory()->for($docA)->keyed('hero')->create(['position' => 3])))
        ->toThrow(QueryException::class);

    $artNull1 = Article::factory()->for($secKeyed)->create(['key' => null, 'position' => 0]);
    $artNull2 = Article::factory()->for($secKeyed)->create(['key' => null, 'position' => 1]);
    $artKeyed = Article::factory()->for($secKeyed)->keyed('lead')->create(['position' => 2]);

    expect($artNull1->id)->not->toBe($artNull2->id);
    expect(fn () => DB::transaction(static fn () => Article::factory()->for($secKeyed)->keyed('lead')->create(['position' => 3])))
        ->toThrow(QueryException::class);

    $blkNull1 = Block::factory()->for($artKeyed)->create(['key' => null, 'slot' => 'default', 'position' => 0]);
    $blkNull2 = Block::factory()->for($artKeyed)->create(['key' => null, 'slot' => 'default', 'position' => 1]);
    $blkKeyed = Block::factory()->for($artKeyed)->keyed('copy')->create(['slot' => 'default', 'position' => 2]);

    expect($blkNull1->id)->not->toBe($blkNull2->id);
    expect(fn () => DB::transaction(static fn () => Block::factory()->for($artKeyed)->keyed('copy')->create(['slot' => 'sidebar', 'position' => 0])))
        ->toThrow(QueryException::class);

    $textBlk = Block::factory()->for($artKeyed)->ofType('text')->create(['position' => 3]);
    TextBlock::factory()->for($textBlk)->create();
    expect(fn () => DB::transaction(static fn () => TextBlock::factory()->for($textBlk)->create()))
        ->toThrow(QueryException::class);

    $listBlk = Block::factory()->for($artKeyed)->ofType('list')->create(['position' => 4]);
    ListBlock::factory()->for($listBlk)->create();
    expect(fn () => DB::transaction(static fn () => ListBlock::factory()->for($listBlk)->create()))
        ->toThrow(QueryException::class);

    $imgBlk = Block::factory()->for($artKeyed)->ofType('image')->create(['position' => 5]);
    ImageBlock::factory()->for($imgBlk)->create();
    expect(fn () => DB::transaction(static fn () => ImageBlock::factory()->for($imgBlk)->create()))
        ->toThrow(QueryException::class);

    $ctaBlk = Block::factory()->for($artKeyed)->ofType('cta')->create(['position' => 6]);
    CtaBlock::factory()->for($ctaBlk)->create();
    expect(fn () => DB::transaction(static fn () => CtaBlock::factory()->for($ctaBlk)->create()))
        ->toThrow(QueryException::class);

    $embedBlk = Block::factory()->for($artKeyed)->ofType('embed')->create(['position' => 7]);
    EmbedBlock::factory()->for($embedBlk)->create();
    expect(fn () => DB::transaction(static fn () => EmbedBlock::factory()->for($embedBlk)->create()))
        ->toThrow(QueryException::class);
});

it('cascades deletes down Document, Section, Article, Block, typed children, and nested ListItems', function (): void {
    $document = Document::factory()->create();
    $section = Section::factory()->for($document)->create();
    $article = Article::factory()->for($section)->create();

    $listPlacement = Block::factory()->for($article)->ofType('list')->create(['position' => 0]);
    $listBlock = ListBlock::factory()->for($listPlacement)->create();
    $parentItem = ListItem::factory()->for($listBlock)->create(['position' => 0]);
    $childItem = ListItem::factory()->for($listBlock)->childOf($parentItem)->create(['position' => 0]);
    $grandChildItem = ListItem::factory()->for($listBlock)->childOf($childItem)->create(['position' => 0]);

    $parentItem->delete();
    contentDatabaseMissing(Tables::name('list_items'), ['id' => $childItem->id]);
    contentDatabaseMissing(Tables::name('list_items'), ['id' => $grandChildItem->id]);

    $survivingRootItem = ListItem::factory()->for($listBlock)->create(['position' => 0]);
    $textPlacement = Block::factory()->for($article)->ofType('text')->create(['position' => 1]);
    $textBlock = TextBlock::factory()->for($textPlacement)->create();
    $imagePlacement = Block::factory()->for($article)->ofType('image')->create(['position' => 2]);
    $imageBlock = ImageBlock::factory()->for($imagePlacement)->create();
    $ctaPlacement = Block::factory()->for($article)->ofType('cta')->create(['position' => 3]);
    $ctaBlock = CtaBlock::factory()->for($ctaPlacement)->create();
    $embedPlacement = Block::factory()->for($article)->ofType('embed')->create(['position' => 4]);
    $embedBlock = EmbedBlock::factory()->for($embedPlacement)->create();

    $textPlacement->delete();
    contentDatabaseMissing(Tables::name('text_blocks'), ['id' => $textBlock->id]);

    $document->delete();

    contentDatabaseMissing(Tables::name('sections'), ['id' => $section->id]);
    contentDatabaseMissing(Tables::name('articles'), ['id' => $article->id]);
    contentDatabaseMissing(Tables::name('blocks'), ['id' => $listPlacement->id]);
    contentDatabaseMissing(Tables::name('list_blocks'), ['id' => $listBlock->id]);
    contentDatabaseMissing(Tables::name('list_items'), ['id' => $survivingRootItem->id]);
    contentDatabaseMissing(Tables::name('image_blocks'), ['id' => $imageBlock->id]);
    contentDatabaseMissing(Tables::name('cta_blocks'), ['id' => $ctaBlock->id]);
    contentDatabaseMissing(Tables::name('embed_blocks'), ['id' => $embedBlock->id]);
});
