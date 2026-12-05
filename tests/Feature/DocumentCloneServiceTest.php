<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Studeo\Content\Actions\UploadContentMediaAction;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\UploadContentMediaInput;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Exceptions\UnsupportedBlockTypeException;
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
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\DocumentCloneService;

function allowAllCycle4CloneAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

function cycle4ClonePngBytes(int $width = 200, int $height = 120): string
{
    $image = new Imagick;
    $image->newImage($width, $height, new ImagickPixel('#0f172a'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

it('deep-clones sections, articles, blocks, all core typed blocks, nested list items, custom block types, and shared media refs in batch', function (): void {
    allowAllCycle4CloneAbilities();
    Storage::fake('public');

    config()->set('content.embeds.enabled', true);
    app()->bind(EmbedResolver::class, static fn (): EmbedResolver => new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            return $params;
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return ['provider' => $provider, 'reference' => $reference, 'params' => $params];
        }
    });
    app()->forgetInstance(BlockTypeRegistry::class);

    $storedMedia = app(UploadContentMediaAction::class)(UploadContentMediaInput::fromValidated([
        'source' => cycle4ClonePngBytes(),
        'preset' => 'image',
    ]), 'actor-1');
    $filesBeforeClone = Storage::disk('public')->allFiles();

    $registry = app(BlockTypeRegistry::class);
    $hydrateBatchCalls = 0;
    $cloneCalls = 0;
    /** @var list<int> $hydratedIds */
    $hydratedIds = [];

    $registry->register(new class(static function (array $ids) use (&$hydrateBatchCalls, &$hydratedIds): void {
        $hydrateBatchCalls++;
        /** @var list<int> $ids */
        $hydratedIds = $ids;
    },
        static function () use (&$cloneCalls): void {
            $cloneCalls++;
        },
    ) implements BlockTypeDefinition {
        /**
         * @param  Closure(list<int>): void  $onHydrate
         * @param  Closure(): void  $onClone
         */
        public function __construct(
            private readonly Closure $onHydrate,
            private readonly Closure $onClone,
        ) {}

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
                    'title' => $payload['caption'] ?? null,
                    'content' => (string) ($payload['metric'] ?? '0'),
                    'format' => TextFormat::Plain->value,
                ],
            );
        }

        public function hydrateBatch(array $blockIds): array
        {
            ($this->onHydrate)($blockIds);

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
            ($this->onClone)();

            return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
        }
    });

    $source = Document::factory()->published()->create([
        'documentable_type' => 'page',
        'documentable_id' => 'clone-source',
        'blueprint_key' => 'landing',
    ]);
    $target = Document::factory()->draft()->create([
        'documentable_type' => 'page',
        'documentable_id' => 'clone-source',
        'blueprint_key' => 'landing',
    ]);

    // Section 0 (hero) -> Article 0 (split) -> Text + Image + CTA + Custom
    $section0 = Section::factory()->create([
        'document_id' => $source->id,
        'key' => 'hero',
        'position' => 0,
        'eyebrow' => 'Welcome',
        'heading' => 'Hero Title',
        'subheading' => 'Hero Sub',
        'icon' => 'sparkles',
        'variant' => 'accent',
        'is_visible' => true,
    ]);
    $article0 = Article::factory()->create([
        'section_id' => $section0->id,
        'key' => 'lead',
        'position' => 0,
        'layout' => 'split',
        'variant' => 'surface',
        'eyebrow' => 'Lead Eyebrow',
        'heading' => 'Lead Heading',
        'subheading' => 'Lead Sub',
        'icon' => 'rocket',
        'is_visible' => false,
    ]);

    $textBlock = Block::factory()->ofType('text')->create([
        'article_id' => $article0->id,
        'slot' => 'main',
        'key' => 'copy',
        'position' => 0,
        'is_visible' => true,
    ]);
    TextBlock::factory()->create([
        'block_id' => $textBlock->id,
        'title' => 'Intro',
        'content' => '**Markdown** copy',
        'format' => TextFormat::Markdown->value,
    ]);

    $imageBlock = Block::factory()->ofType('image')->create([
        'article_id' => $article0->id,
        'slot' => 'media',
        'key' => 'cover',
        'position' => 0,
        'is_visible' => true,
    ]);
    ImageBlock::factory()->create([
        'block_id' => $imageBlock->id,
        'media_ref' => $storedMedia->mediaRef,
        'media_preset' => 'image',
        'title' => 'Cover Title',
        'alt_text' => 'Cover Alt',
        'caption' => 'Cover Caption',
        'link_url' => 'https://example.test/cover',
        'focal_x' => 32.5,
        'focal_y' => 68.25,
        'frame' => 'polaroid',
        'lightbox' => true,
    ]);

    $ctaBlock = Block::factory()->ofType('cta')->create([
        'article_id' => $article0->id,
        'slot' => 'actions',
        'key' => 'primary_cta',
        'position' => 0,
        'is_visible' => false,
    ]);
    CtaBlock::factory()->create([
        'block_id' => $ctaBlock->id,
        'label' => 'Start Now',
        'url' => '/start',
        'target' => CtaTarget::Blank->value,
        'variant' => 'primary',
        'icon' => 'arrow-right',
    ]);

    $customBlockA = Block::factory()->ofType('stat_card')->create([
        'article_id' => $article0->id,
        'slot' => 'aside',
        'key' => 'uptime',
        'position' => 0,
    ]);
    TextBlock::factory()->create([
        'block_id' => $customBlockA->id,
        'title' => 'Uptime',
        'content' => '99.99%',
        'format' => TextFormat::Plain->value,
    ]);

    // Section 1 (details, hidden) -> Article 0 (nested list + embed + second custom block)
    $section1 = Section::factory()->hidden()->create([
        'document_id' => $source->id,
        'key' => 'details',
        'position' => 1,
        'heading' => 'Details',
    ]);
    $article1 = Article::factory()->create([
        'section_id' => $section1->id,
        'key' => null,
        'position' => 0,
        'layout' => 'default',
    ]);

    $listBlockWrapper = Block::factory()->ofType('list')->create([
        'article_id' => $article1->id,
        'slot' => 'default',
        'key' => 'checklist',
        'position' => 0,
    ]);
    $listBlock = ListBlock::factory()->create([
        'block_id' => $listBlockWrapper->id,
        'title' => 'Roadmap',
        'intro' => 'Phase 1',
        'outro' => 'Done',
        'variant' => 'numbered',
    ]);

    $root1 = ListItem::factory()->create([
        'list_block_id' => $listBlock->id,
        'parent_id' => null,
        'position' => 0,
        'label' => 'Root 1',
        'body' => 'Body R1',
        'url' => '/r1',
        'icon' => 'flag',
    ]);
    $root2 = ListItem::factory()->create([
        'list_block_id' => $listBlock->id,
        'parent_id' => null,
        'position' => 1,
        'label' => 'Root 2',
    ]);
    $child1 = ListItem::factory()->childOf($root1)->create([
        'position' => 0,
        'label' => 'Child 1',
    ]);
    $child2 = ListItem::factory()->childOf($root1)->create([
        'position' => 1,
        'label' => 'Child 2',
    ]);
    $grandchild = ListItem::factory()->childOf($child1)->create([
        'position' => 0,
        'label' => 'Grandchild 1',
        'url' => 'https://example.test/gc',
    ]);

    $embedBlock = Block::factory()->ofType('embed')->create([
        'article_id' => $article1->id,
        'slot' => 'default',
        'key' => 'promo_video',
        'position' => 1,
    ]);
    EmbedBlock::factory()->create([
        'block_id' => $embedBlock->id,
        'provider' => 'youtube',
        'reference' => 'dQw4w9WgXcQ',
        'params' => ['start' => 15, 'muted' => true],
    ]);

    $customBlockB = Block::factory()->ofType('stat_card')->create([
        'article_id' => $article1->id,
        'slot' => 'default',
        'key' => 'customers',
        'position' => 2,
    ]);
    TextBlock::factory()->create([
        'block_id' => $customBlockB->id,
        'title' => 'Customers',
        'content' => '420+',
        'format' => TextFormat::Plain->value,
    ]);

    app(DocumentCloneService::class)->cloneTree($source, $target);

    // Custom block type hydrated all instances across sections in a single batch call.
    expect($hydrateBatchCalls)->toBe(1)
        ->and($cloneCalls)->toBe(2)
        ->and($hydratedIds)->toHaveCount(2);

    // Zero duplicate media files written on disk.
    expect(Storage::disk('public')->allFiles())->toBe($filesBeforeClone);

    // Target holds fresh cloned sections, articles, blocks, and typed children.
    $clonedSections = Section::query()->where('document_id', $target->id)->ordered()->get();
    $clonedSection0 = $clonedSections[0] ?? null;
    $clonedSection1 = $clonedSections[1] ?? null;
    assert($clonedSection0 instanceof Section);
    assert($clonedSection1 instanceof Section);

    expect($clonedSections)->toHaveCount(2)
        ->and($clonedSection0->id)->not->toBe($section0->id)
        ->and($clonedSection0->key)->toBe('hero')
        ->and($clonedSection0->eyebrow)->toBe('Welcome')
        ->and($clonedSection0->heading)->toBe('Hero Title')
        ->and($clonedSection0->subheading)->toBe('Hero Sub')
        ->and($clonedSection0->icon)->toBe('sparkles')
        ->and($clonedSection0->variant)->toBe('accent')
        ->and($clonedSection0->is_visible)->toBeTrue()
        ->and($clonedSection1->id)->not->toBe($section1->id)
        ->and($clonedSection1->key)->toBe('details')
        ->and($clonedSection1->is_visible)->toBeFalse();

    $clonedArticle0 = Article::query()->where('section_id', $clonedSection0->id)->ordered()->firstOrFail();
    expect($clonedArticle0->id)->not->toBe($article0->id)
        ->and($clonedArticle0->key)->toBe('lead')
        ->and($clonedArticle0->layout)->toBe('split')
        ->and($clonedArticle0->variant)->toBe('surface')
        ->and($clonedArticle0->eyebrow)->toBe('Lead Eyebrow')
        ->and($clonedArticle0->heading)->toBe('Lead Heading')
        ->and($clonedArticle0->subheading)->toBe('Lead Sub')
        ->and($clonedArticle0->icon)->toBe('rocket')
        ->and($clonedArticle0->is_visible)->toBeFalse();

    $clonedBlocks0 = Block::query()->where('article_id', $clonedArticle0->id)->orderBy('slot')->orderBy('position')->get()->keyBy('key');
    expect($clonedBlocks0->keys()->all())->toEqualCanonicalizing(['copy', 'cover', 'primary_cta', 'uptime']);

    $clonedText = $clonedBlocks0['copy'] ?? null;
    assert($clonedText instanceof Block);
    expect($clonedText->id)->not->toBe($textBlock->id)
        ->and($clonedText->slot)->toBe('main')
        ->and($clonedText->textBlock?->id)->not->toBe($textBlock->textBlock?->id)
        ->and($clonedText->textBlock?->title)->toBe('Intro')
        ->and($clonedText->textBlock?->content)->toBe('**Markdown** copy')
        ->and($clonedText->textBlock?->format)->toBe(TextFormat::Markdown);

    $clonedImage = $clonedBlocks0['cover'] ?? null;
    assert($clonedImage instanceof Block);
    expect($clonedImage->id)->not->toBe($imageBlock->id)
        ->and($clonedImage->slot)->toBe('media')
        ->and($clonedImage->imageBlock?->id)->not->toBe($imageBlock->imageBlock?->id)
        ->and($clonedImage->imageBlock?->media_ref)->toBe($storedMedia->mediaRef)
        ->and($clonedImage->imageBlock?->media_preset)->toBe('image')
        ->and($clonedImage->imageBlock?->title)->toBe('Cover Title')
        ->and($clonedImage->imageBlock?->alt_text)->toBe('Cover Alt')
        ->and($clonedImage->imageBlock?->caption)->toBe('Cover Caption')
        ->and($clonedImage->imageBlock?->link_url)->toBe('https://example.test/cover')
        ->and($clonedImage->imageBlock?->focal_x)->toBe(32.5)
        ->and($clonedImage->imageBlock?->focal_y)->toBe(68.25)
        ->and($clonedImage->imageBlock?->frame)->toBe('polaroid')
        ->and($clonedImage->imageBlock?->lightbox)->toBeTrue();

    $clonedCta = $clonedBlocks0['primary_cta'] ?? null;
    assert($clonedCta instanceof Block);
    expect($clonedCta->id)->not->toBe($ctaBlock->id)
        ->and($clonedCta->slot)->toBe('actions')
        ->and($clonedCta->is_visible)->toBeFalse()
        ->and($clonedCta->ctaBlock?->label)->toBe('Start Now')
        ->and($clonedCta->ctaBlock?->url)->toBe('/start')
        ->and($clonedCta->ctaBlock?->target)->toBe(CtaTarget::Blank)
        ->and($clonedCta->ctaBlock?->variant)->toBe('primary')
        ->and($clonedCta->ctaBlock?->icon)->toBe('arrow-right');

    $clonedCustomA = $clonedBlocks0['uptime'] ?? null;
    assert($clonedCustomA instanceof Block);
    expect($clonedCustomA->type)->toBe('stat_card')
        ->and($clonedCustomA->slot)->toBe('aside')
        ->and(TextBlock::query()->where('block_id', $clonedCustomA->id)->value('content'))->toBe('99.99%');

    $clonedArticle1 = Article::query()->where('section_id', $clonedSection1->id)->ordered()->firstOrFail();
    expect($clonedArticle1->key)->toBeNull()
        ->and($clonedArticle1->layout)->toBe('default');

    $clonedBlocks1 = Block::query()->where('article_id', $clonedArticle1->id)->ordered()->get()->keyBy('key');
    $clonedListWrapper = $clonedBlocks1['checklist'] ?? null;
    assert($clonedListWrapper instanceof Block);
    $clonedList = $clonedListWrapper->listBlock;
    expect($clonedList)->not->toBeNull()
        ->and($clonedList?->id)->not->toBe($listBlock->id)
        ->and($clonedList?->title)->toBe('Roadmap')
        ->and($clonedList?->intro)->toBe('Phase 1')
        ->and($clonedList?->outro)->toBe('Done')
        ->and($clonedList?->variant)->toBe('numbered');

    $clonedItems = ListItem::query()->where('list_block_id', $clonedList?->id)->orderBy('id')->get()->keyBy('label');
    $clonedRoot1 = $clonedItems['Root 1'] ?? null;
    $clonedRoot2 = $clonedItems['Root 2'] ?? null;
    $clonedChild1 = $clonedItems['Child 1'] ?? null;
    $clonedChild2 = $clonedItems['Child 2'] ?? null;
    $clonedGrandchild1 = $clonedItems['Grandchild 1'] ?? null;
    assert($clonedRoot1 instanceof ListItem);
    assert($clonedRoot2 instanceof ListItem);
    assert($clonedChild1 instanceof ListItem);
    assert($clonedChild2 instanceof ListItem);
    assert($clonedGrandchild1 instanceof ListItem);

    expect($clonedItems)->toHaveCount(5)
        ->and($clonedRoot1->id)->not->toBe($root1->id)
        ->and($clonedRoot1->parent_id)->toBeNull()
        ->and($clonedRoot1->body)->toBe('Body R1')
        ->and($clonedRoot1->url)->toBe('/r1')
        ->and($clonedRoot1->icon)->toBe('flag')
        ->and($clonedRoot2->parent_id)->toBeNull()
        ->and($clonedRoot2->position)->toBe(1)
        ->and($clonedChild1->parent_id)->toBe($clonedRoot1->id)
        ->and($clonedChild2->parent_id)->toBe($clonedRoot1->id)
        ->and($clonedChild2->position)->toBe(1)
        ->and($clonedGrandchild1->parent_id)->toBe($clonedChild1->id)
        ->and($clonedGrandchild1->url)->toBe('https://example.test/gc');

    $clonedEmbed = $clonedBlocks1['promo_video'] ?? null;
    assert($clonedEmbed instanceof Block);
    $clonedEmbedBlock = $clonedEmbed->embedBlock;
    assert($clonedEmbedBlock instanceof EmbedBlock);
    $clonedEmbedParams = $clonedEmbedBlock->params ?? [];
    ksort($clonedEmbedParams);

    expect($clonedEmbedBlock->id)->not->toBe($embedBlock->embedBlock?->id)
        ->and($clonedEmbedBlock->provider)->toBe('youtube')
        ->and($clonedEmbedBlock->reference)->toBe('dQw4w9WgXcQ')
        ->and($clonedEmbedParams)->toBe(['muted' => true, 'start' => 15]);

    $clonedCustomB = $clonedBlocks1['customers'] ?? null;
    assert($clonedCustomB instanceof Block);
    expect(TextBlock::query()->where('block_id', $clonedCustomB->id)->value('content'))->toBe('420+');

    // Source tree stays completely intact and separate from target.
    expect(Section::query()->where('document_id', $source->id)->count())->toBe(2)
        ->and($source->fresh()?->state)->toBe(DocumentState::Published)
        ->and($target->fresh()?->state)->toBe(DocumentState::Draft);
});

it('handles empty source trees, rejects cloning into the same document, and rolls back partial writes on unregistered block types', function (): void {
    $cloner = app(DocumentCloneService::class);
    $source = Document::factory()->published()->create(['documentable_type' => 'page', 'documentable_id' => 'empty-src']);
    $target = Document::factory()->draft()->create(['documentable_type' => 'page', 'documentable_id' => 'empty-src']);

    $cloner->cloneTree($source, $target);
    expect(Section::query()->where('document_id', $target->id)->count())->toBe(0);

    expect(fn () => $cloner->cloneTree($source, $source))
        ->toThrow(InvalidArgumentException::class, 'distinct');

    $section = Section::factory()->create(['document_id' => $source->id, 'key' => 'sec']);
    $article = Article::factory()->create(['section_id' => $section->id, 'key' => 'art']);
    Block::factory()->ofType('unregistered_widget')->create(['article_id' => $article->id, 'key' => 'bad']);

    expect(fn () => $cloner->cloneTree($source, $target))
        ->toThrow(UnsupportedBlockTypeException::class);

    expect(Section::query()->where('document_id', $target->id)->count())->toBe(0);
});
