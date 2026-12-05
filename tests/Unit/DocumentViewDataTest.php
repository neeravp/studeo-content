<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Studeo\Content\Data\ArticleData;
use Studeo\Content\Data\BlockData;
use Studeo\Content\Data\ContentCapabilitiesData;
use Studeo\Content\Data\CtaBlockData;
use Studeo\Content\Data\DocumentData;
use Studeo\Content\Data\EmbedBlockData;
use Studeo\Content\Data\ImageBlockData;
use Studeo\Content\Data\ListBlockData;
use Studeo\Content\Data\ListItemData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\SectionData;
use Studeo\Content\Data\TextBlockData;
use Studeo\Content\DocumentView;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Support\OutputData;

it('serializes BackedEnum properties and nested enums to scalar values on OutputData', function (): void {
    $dto = new readonly class(DocumentState::Draft, [TextFormat::Markdown, CtaTarget::Blank]) extends OutputData
    {
        /**
         * @param  list<BackedEnum>  $formats
         */
        public function __construct(
            public DocumentState $documentState,
            public array $formats,
        ) {}
    };

    expect($dto->toArray())->toBe([
        'document_state' => 'draft',
        'formats' => ['markdown', '_blank'],
    ]);
});

it('round-trips all Cycle 5 *Data output DTOs via recursive snake_case toArray and fromArray', function (): void {
    $capabilities = ContentCapabilities::repeatableArticles(
        minArticles: 1,
        maxArticles: 4,
        allowedLayouts: ['grid', 'split'],
        allowedVariants: ['surface', 'accent'],
    );
    $capabilitiesData = ContentCapabilitiesData::fromCapabilities($capabilities);

    expect($capabilitiesData->toCapabilities())->toEqual($capabilities)
        ->and(ContentCapabilitiesData::fromArray($capabilitiesData->toArray()))->toEqual($capabilitiesData);

    $media = new ResolvedMediaData(
        mediaRef: 'media/hero',
        preset: 'hero',
        url: 'https://cdn.example.com/hero-1200.webp',
        srcset: 'https://cdn.example.com/hero-600.webp 600w, https://cdn.example.com/hero-1200.webp 1200w',
        width: 1200,
        height: 800,
        mimeType: 'image/webp',
    );
    expect(ResolvedMediaData::fromArray($media->toArray()))->toEqual($media);

    $grandchild = new ListItemData(
        id: 12,
        parentId: 11,
        position: 0,
        label: 'Grandchild',
        body: 'Nested details',
        url: '/docs/nested',
        icon: 'dot',
    );
    $child = new ListItemData(
        id: 11,
        parentId: 10,
        position: 0,
        label: 'Child',
        body: null,
        url: null,
        icon: null,
        children: [$grandchild],
    );
    $rootItem = new ListItemData(
        id: 10,
        parentId: null,
        position: 0,
        label: 'Root',
        body: 'Top item',
        url: 'https://example.com/top',
        icon: 'check',
        children: [$child],
    );

    $textData = new TextBlockData(
        title: 'Overview',
        content: '**Hello**',
        format: TextFormat::Markdown,
        renderedHtml: "<p><strong>Hello</strong></p>\n",
    );
    $listData = new ListBlockData(
        title: 'Checklist',
        intro: 'Steps',
        outro: 'Done',
        variant: 'numbered',
        items: [$rootItem],
    );
    $imageData = new ImageBlockData(
        mediaRef: 'media/hero',
        mediaPreset: 'hero',
        title: 'Hero Image',
        altText: 'Team collaborating',
        caption: 'HQ studio',
        linkUrl: 'https://example.com/team',
        focalX: 50.0,
        focalY: 25.5,
        frame: 'polaroid',
        lightbox: true,
        media: $media,
    );
    $ctaData = new CtaBlockData(
        label: 'Get Started',
        url: '/start',
        target: CtaTarget::Blank,
        variant: 'primary',
        icon: 'arrow-right',
    );
    $embedData = (new EmbedBlockData(
        provider: 'youtube',
        reference: 'abc123',
        params: ['autoplay' => false, 'start' => 15],
    ))->withResolved(['embed_url' => 'https://www.youtube-nocookie.com/embed/abc123', 'token' => 'live']);

    expect($embedData->resolved)->toBe(['embed_url' => 'https://www.youtube-nocookie.com/embed/abc123', 'token' => 'live']);

    $imageFromIntJson = ImageBlockData::fromArray([
        'media_ref' => null,
        'media_preset' => null,
        'title' => null,
        'alt_text' => '',
        'caption' => null,
        'link_url' => null,
        'focal_x' => 50,
        'focal_y' => null,
        'frame' => null,
        'lightbox' => false,
        'media' => null,
    ]);
    expect($imageFromIntJson->focalX)->toBe(50.0)
        ->and($imageFromIntJson->focalY)->toBeNull()
        ->and($imageFromIntJson->media)->toBeNull();

    $textBlock = new BlockData(1, 'text', 'default', 'intro', 0, true, $textData);
    $listBlock = new BlockData(2, 'list', 'default', 'steps', 1, true, $listData);
    $imageBlock = new BlockData(3, 'image', 'media', 'cover', 0, true, $imageData);
    $ctaBlock = new BlockData(4, 'cta', 'actions', 'primary', 0, true, $ctaData);
    $embedBlock = new BlockData(5, 'embed', 'widget', 'video', 0, false, $embedData);
    $customBlock = new BlockData(6, 'stat_card', 'sidebar', 'kpi', 0, true, ['metric' => '99.9%', 'caption' => 'Uptime']);
    $emptyBlock = new BlockData(7, 'divider', 'default', null, 1, true, null);

    expect($textBlock->text())->toBe($textData)
        ->and($textBlock->list())->toBeNull()
        ->and($listBlock->list())->toBe($listData)
        ->and($imageBlock->image())->toBe($imageData)
        ->and($ctaBlock->cta())->toBe($ctaData)
        ->and($embedBlock->embed())->toBe($embedData)
        ->and($customBlock->text())->toBeNull()
        ->and($emptyBlock->payload)->toBeNull();

    $updatedEmbedBlock = $embedBlock->withPayload($embedData->withResolved(['token' => 'fresh']));
    expect($updatedEmbedBlock->embed()?->resolved)->toBe(['token' => 'fresh']);

    $article = new ArticleData(
        id: 100,
        key: 'main',
        position: 0,
        layout: 'split',
        variant: 'surface',
        eyebrow: 'Intro',
        heading: 'Welcome',
        subheading: 'Details',
        icon: 'sparkles',
        isVisible: true,
        blocks: [$textBlock, $listBlock, $imageBlock, $ctaBlock, $embedBlock, $customBlock, $emptyBlock],
    );

    expect($article->visibleBlocks())->toHaveCount(6)
        ->and($article->blocksInSlot('default'))->toHaveCount(3)
        ->and($article->blocksInSlot('media'))->toHaveCount(1)
        ->and($article->slots())->toBe(['default', 'media', 'actions', 'widget', 'sidebar'])
        ->and($article->block('intro'))->toBe($textBlock)
        ->and($article->block('missing'))->toBeNull();

    $hiddenArticle = new ArticleData(
        id: 101,
        key: 'hidden_art',
        position: 1,
        layout: 'default',
        variant: null,
        eyebrow: null,
        heading: null,
        subheading: null,
        icon: null,
        isVisible: false,
        blocks: [],
    );

    $section = new SectionData(
        id: 200,
        key: 'hero',
        position: 0,
        eyebrow: 'Top',
        heading: 'Hero Band',
        subheading: 'Subtitle',
        icon: 'star',
        variant: 'brand',
        isVisible: true,
        articles: [$article, $hiddenArticle],
    );

    expect($section->visibleArticles())->toBe([$article])
        ->and($section->article('main'))->toBe($article)
        ->and($section->article('missing'))->toBeNull();

    $document = new DocumentData(
        id: 300,
        documentableType: 'page',
        documentableId: 'home',
        state: DocumentState::Published,
        blueprintKey: 'landing',
        version: 4,
        publishedAt: '2026-11-23T12:00:00+00:00',
        capabilities: $capabilitiesData,
        sections: [$section],
    );

    $array = $document->toArray();
    $json = json_encode($document, JSON_THROW_ON_ERROR);
    /** @var array<string, mixed> $decoded */
    $decoded = json_decode($json, true, flags: JSON_THROW_ON_ERROR);

    expect($array)->toHaveKeys(['id', 'documentable_type', 'documentable_id', 'state', 'blueprint_key', 'version', 'published_at', 'capabilities', 'sections'])
        ->and($array['state'])->toBe('published')
        ->and($decoded)->toEqual($array)
        ->and(DocumentData::fromArray($decoded))->toEqual($document);
});

it('builds DocumentView with sequential traversal, slot partitioning, and pre-indexed dot-path lookup', function (): void {
    $capabilities = ContentCapabilitiesData::fromCapabilities(ContentCapabilities::freeform());

    $unkeyedSlotBlock = new BlockData(
        id: 1,
        type: 'text',
        slot: 'aside',
        key: null,
        position: 0,
        isVisible: true,
        payload: new TextBlockData(null, 'Unkeyed aside block', TextFormat::Plain, '<p>Unkeyed aside block</p>'),
    );
    $keyedSlotBlock = new BlockData(
        id: 2,
        type: 'cta',
        slot: 'aside',
        key: 'signup',
        position: 1,
        isVisible: true,
        payload: new CtaBlockData('Sign up', '/signup'),
    );

    $keyedArticle = new ArticleData(
        id: 10,
        key: 'lead',
        position: 0,
        layout: 'default',
        variant: null,
        eyebrow: null,
        heading: 'Lead',
        subheading: null,
        icon: null,
        isVisible: true,
        blocks: [$unkeyedSlotBlock, $keyedSlotBlock],
    );

    $unkeyedArticle = new ArticleData(
        id: 11,
        key: null,
        position: 1,
        layout: 'default',
        variant: null,
        eyebrow: null,
        heading: 'Unkeyed',
        subheading: null,
        icon: null,
        isVisible: true,
        blocks: [new BlockData(3, 'text', 'default', 'orphan', 0, true, new TextBlockData(null, 'Ignored key', TextFormat::Plain, 'Ignored key'))],
    );

    $visibleSection = new SectionData(
        id: 20,
        key: 'hero',
        position: 0,
        eyebrow: null,
        heading: 'Hero',
        subheading: null,
        icon: null,
        variant: null,
        isVisible: true,
        articles: [$keyedArticle, $unkeyedArticle],
    );

    $unkeyedHiddenSection = new SectionData(
        id: 21,
        key: null,
        position: 1,
        eyebrow: null,
        heading: 'Unkeyed Hidden',
        subheading: null,
        icon: null,
        variant: null,
        isVisible: false,
        articles: [],
    );

    $documentData = new DocumentData(
        id: 30,
        documentableType: 'page',
        documentableId: 'about',
        state: DocumentState::Published,
        blueprintKey: null,
        version: 2,
        publishedAt: '2026-11-23T12:00:00+00:00',
        capabilities: $capabilities,
        sections: [$visibleSection, $unkeyedHiddenSection],
    );

    $view = new DocumentView($documentData);

    expect($view)->toBeInstanceOf(Arrayable::class)
        ->and($view)->toBeInstanceOf(JsonSerializable::class)
        ->and($view->document())->toBe($documentData)
        ->and($view->capabilities())->toBe($capabilities)
        ->and($view->sections())->toHaveCount(2)
        ->and($view->visibleSections())->toBe([$visibleSection])
        ->and($view->section('hero'))->toBe($visibleSection)
        ->and($view->section('missing'))->toBeNull()
        ->and($view->article('hero.lead'))->toBe($keyedArticle)
        ->and($view->article('hero.missing'))->toBeNull()
        ->and($view->article('hero'))->toBeNull()
        ->and($view->block('hero.lead.signup'))->toBe($keyedSlotBlock)
        ->and($view->block('hero.lead.missing'))->toBeNull()
        ->and($view->blocksInSlot('hero.lead', 'aside'))->toBe([$unkeyedSlotBlock, $keyedSlotBlock])
        ->and($view->blocksInSlot('hero.lead', 'empty_slot'))->toBe([])
        ->and($view->blocksInSlot('missing.article', 'aside'))->toBe([])
        ->and($view->has('hero'))->toBeTrue()
        ->and($view->has('hero.lead'))->toBeTrue()
        ->and($view->has('hero.lead.signup'))->toBeTrue()
        ->and($view->has('hero.lead.unknown'))->toBeFalse()
        ->and($view->has('invalid..path'))->toBeFalse();

    $roundTripped = DocumentView::fromArray(json_decode(json_encode($view, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR));

    expect($roundTripped->toArray())->toBe($view->toArray())
        ->and($roundTripped->block('hero.lead.signup'))->toEqual($keyedSlotBlock)
        ->and($roundTripped->blocksInSlot('hero.lead', 'aside'))->toHaveCount(2);
});
