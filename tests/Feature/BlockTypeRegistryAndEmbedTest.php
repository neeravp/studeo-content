<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Exceptions\InvalidEmbedException;
use Studeo\Content\Exceptions\UnsupportedBlockTypeException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\CtaBlock;
use Studeo\Content\Models\EmbedBlock;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\BlockTypes\EmbedBlockDefinition;
use Studeo\Content\Services\EmbedPayloadGuard;
use Studeo\Content\Services\NullEmbedResolver;

it('manages core and custom definitions and performs batch hydration in BlockTypeRegistry', function (): void {
    $registry = app(BlockTypeRegistry::class);

    expect($registry->types())->toBe(['text', 'list', 'image', 'cta', 'embed'])
        ->and($registry->has('text'))->toBeTrue()
        ->and($registry->has('nonexistent'))->toBeFalse()
        ->and($registry->all())->toHaveCount(5)
        ->and(fn () => $registry->get('nonexistent'))->toThrow(UnsupportedBlockTypeException::class, 'not registered');

    $duplicateText = new class implements BlockTypeDefinition
    {
        public function type(): string
        {
            return 'text';
        }

        public function modelClass(): string
        {
            return TextBlock::class;
        }

        public function defaultPayload(): array
        {
            return [];
        }

        public function validatePayload(array $payload): array
        {
            return $payload;
        }

        public function persist(int $blockId, array $payload): Model
        {
            return TextBlock::query()->where('block_id', $blockId)->firstOrFail();
        }

        public function hydrateBatch(array $blockIds): array
        {
            return [];
        }

        public function serialize(Model $typedBlock): array
        {
            return [];
        }

        public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
        {
            return $sourceTypedBlock;
        }
    };

    expect(fn () => $registry->register($duplicateText))
        ->toThrow(UnsupportedBlockTypeException::class, 'already registered');

    $invalidTypeDef = new class implements BlockTypeDefinition
    {
        public function type(): string
        {
            return 'Invalid.Type';
        }

        public function modelClass(): string
        {
            return Model::class;
        }

        public function defaultPayload(): array
        {
            return [];
        }

        public function validatePayload(array $payload): array
        {
            return [];
        }

        public function persist(int $blockId, array $payload): Model
        {
            throw new BadMethodCallException('unused');
        }

        public function hydrateBatch(array $blockIds): array
        {
            return [];
        }

        public function serialize(Model $typedBlock): array
        {
            return [];
        }

        public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
        {
            throw new BadMethodCallException('unused');
        }
    };

    expect(fn () => $registry->register($invalidTypeDef))
        ->toThrow(InvalidArgumentException::class);

    $article = Article::factory()->create();
    $textBlock = Block::factory()->ofType('text')->create(['article_id' => $article->id, 'position' => 0]);
    TextBlock::factory()->create(['block_id' => $textBlock->id, 'content' => 'Hello']);
    $ctaBlock = Block::factory()->ofType('cta')->create(['article_id' => $article->id, 'position' => 1]);
    CtaBlock::factory()->create(['block_id' => $ctaBlock->id, 'label' => 'Start', 'url' => '/start']);

    $customBlock = Block::factory()->ofType('custom_stat')->create(['article_id' => $article->id, 'position' => 2]);
    $customHydratedModel = new TextBlock(['block_id' => $customBlock->id, 'content' => '99%', 'format' => TextFormat::Plain]);

    $customRegistry = new BlockTypeRegistry($registry->all());
    $customRegistry->register(new class($customHydratedModel) implements BlockTypeDefinition
    {
        public function __construct(private readonly Model $stubModel) {}

        public function type(): string
        {
            return 'custom_stat';
        }

        public function modelClass(): string
        {
            return TextBlock::class;
        }

        public function defaultPayload(): array
        {
            return ['stat' => '0'];
        }

        public function validatePayload(array $payload): array
        {
            return $payload;
        }

        public function persist(int $blockId, array $payload): Model
        {
            return $this->stubModel;
        }

        public function hydrateBatch(array $blockIds): array
        {
            return $blockIds === [] ? [] : [$blockIds[0] => $this->stubModel];
        }

        public function serialize(Model $typedBlock): array
        {
            return ['stat' => '99%'];
        }

        public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
        {
            return $this->stubModel;
        }
    });

    $hydrated = $customRegistry->hydrateBatch([$textBlock, $ctaBlock, $customBlock]);

    expect($hydrated)->toHaveKeys([$textBlock->id, $ctaBlock->id, $customBlock->id])
        ->and($hydrated[$textBlock->id])->toBeInstanceOf(TextBlock::class)
        ->and($hydrated[$ctaBlock->id])->toBeInstanceOf(CtaBlock::class)
        ->and($hydrated[$customBlock->id])->toBe($customHydratedModel);
});

it('validates, persists idempotently, serializes, and clones core typed blocks including nested ListItems', function (): void {
    $registry = app(BlockTypeRegistry::class);
    $article = Article::factory()->create();

    $textDef = $registry->get('text');
    expect($textDef->modelClass())->toBe(TextBlock::class)
        ->and($textDef->defaultPayload())->toMatchArray(['content' => '', 'format' => 'plain'])
        ->and(fn () => $textDef->validatePayload(['content' => 'x', 'format' => 'rst']))->toThrow(ValidationException::class);

    $textBlock = Block::factory()->ofType('text')->create(['article_id' => $article->id, 'position' => 0]);
    $textModel = $textDef->persist($textBlock->id, $textDef->validatePayload(['title' => 'Intro', 'content' => '**Hi**', 'format' => 'markdown']));
    $textUpdated = $textDef->persist($textBlock->id, $textDef->validatePayload(['title' => 'Updated', 'content' => 'Body', 'format' => 'plain']));
    expect($textUpdated->getKey())->toBe($textModel->getKey())
        ->and($textDef->serialize($textUpdated))->toMatchArray(['title' => 'Updated', 'content' => 'Body', 'format' => 'plain']);

    $ctaDef = $registry->get('cta');
    expect(fn () => $ctaDef->validatePayload(['label' => '', 'url' => '/go']))->toThrow(ValidationException::class)
        ->and(fn () => $ctaDef->validatePayload(['label' => 'Go', 'url' => 'javascript:alert(1)']))->toThrow(ValidationException::class)
        ->and(fn () => $ctaDef->validatePayload(['label' => 'Go', 'url' => '/go', 'target' => '_top']))->toThrow(ValidationException::class);

    $ctaBlock = Block::factory()->ofType('cta')->create(['article_id' => $article->id, 'position' => 1]);
    $ctaModel = $ctaDef->persist($ctaBlock->id, $ctaDef->validatePayload(['label' => 'Join', 'url' => 'https://example.test/join', 'target' => CtaTarget::Blank->value]));
    expect($ctaDef->serialize($ctaModel))->toMatchArray([
        'label' => 'Join',
        'url' => 'https://example.test/join',
        'target' => '_blank',
    ]);

    $imageDef = $registry->get('image');
    expect(fn () => $imageDef->validatePayload(['link_url' => 'javascript:alert(1)']))->toThrow(ValidationException::class)
        ->and(fn () => $imageDef->validatePayload(['focal_x' => 120]))->toThrow(ValidationException::class);

    $imageBlock = Block::factory()->ofType('image')->create(['article_id' => $article->id, 'position' => 2]);
    $imageCloneTarget = Block::factory()->ofType('image')->create(['article_id' => $article->id, 'position' => 3]);
    $imageModel = $imageDef->persist($imageBlock->id, $imageDef->validatePayload([
        'media_ref' => 'images/01abcdef',
        'media_preset' => 'image',
        'alt_text' => 'Hero shot',
        'focal_x' => 25.5,
        'focal_y' => 75.0,
        'lightbox' => true,
    ]));
    $clonedImage = $imageDef->cloneToBlock($imageModel, $imageCloneTarget->id);
    expect($clonedImage)->toBeInstanceOf(ImageBlock::class)
        ->and($clonedImage->getAttribute('media_ref'))->toBe('images/01abcdef')
        ->and($clonedImage->getAttribute('focal_x'))->toBe(25.5);

    $listDef = $registry->get('list');
    expect(fn () => $listDef->validatePayload(['variant' => 'Bad.Variant']))->toThrow(ValidationException::class);

    $sourceListBlock = Block::factory()->ofType('list')->create(['article_id' => $article->id, 'position' => 4]);
    /** @var ListBlock $sourceList */
    $sourceList = $listDef->persist($sourceListBlock->id, $listDef->validatePayload(['title' => 'Steps', 'variant' => 'numbered']));

    $root = ListItem::factory()->create(['list_block_id' => $sourceList->id, 'position' => 0, 'label' => 'Root']);
    $child = ListItem::factory()->childOf($root)->create(['position' => 0, 'label' => 'Child']);
    $grandchild = ListItem::factory()->childOf($child)->create(['position' => 0, 'label' => 'Grandchild']);

    $hydratedLists = $listDef->hydrateBatch([$sourceListBlock->id]);
    /** @var ListBlock $hydratedSource */
    $hydratedSource = $hydratedLists[$sourceListBlock->id];
    expect($hydratedSource->relationLoaded('items'))->toBeTrue()
        ->and($hydratedSource->items)->toHaveCount(3);

    $targetListBlock = Block::factory()->ofType('list')->create(['article_id' => $article->id, 'position' => 5]);
    /** @var ListBlock $clonedList */
    $clonedList = $listDef->cloneToBlock($hydratedSource, $targetListBlock->id);

    $clonedItems = ListItem::query()->where('list_block_id', $clonedList->id)->orderBy('id')->get();
    $clonedRoot = $clonedItems->get(0);
    $clonedChild = $clonedItems->get(1);
    $clonedGrandchild = $clonedItems->get(2);

    expect($clonedItems)->toHaveCount(3)
        ->and($clonedRoot)->toBeInstanceOf(ListItem::class)
        ->and($clonedChild)->toBeInstanceOf(ListItem::class)
        ->and($clonedGrandchild)->toBeInstanceOf(ListItem::class)
        ->and($clonedRoot?->parent_id)->toBeNull()
        ->and($clonedChild?->parent_id)->toBe($clonedRoot?->id)
        ->and($clonedGrandchild?->parent_id)->toBe($clonedChild?->id)
        ->and($clonedGrandchild?->id)->not->toBe($grandchild->id);
});

it('fails closed when embeds are disabled or unallowlisted and blocks raw HTML, scripts, and non-scalar params', function (): void {
    $nullResolver = app(NullEmbedResolver::class);
    $guard = app(EmbedPayloadGuard::class);
    $embedDef = app(BlockTypeRegistry::class)->get('embed');

    expect($embedDef->modelClass())->toBe(EmbedBlock::class)
        ->and(fn () => $nullResolver->validate('youtube', 'dQw4w9WgXcQ'))->toThrow(InvalidEmbedException::class, 'disabled')
        ->and(fn () => $nullResolver->resolve('youtube', 'dQw4w9WgXcQ'))->toThrow(InvalidEmbedException::class, 'disabled')
        ->and(fn () => $guard->assertSafe('youtube', 'dQw4w9WgXcQ'))->toThrow(InvalidEmbedException::class, 'disabled')
        ->and(fn () => $embedDef->validatePayload(['provider' => 'youtube', 'reference' => 'abc']))->toThrow(InvalidEmbedException::class, 'disabled');

    config()->set('content.embeds.enabled', true);

    expect(fn () => $nullResolver->validate('youtube', 'dQw4w9WgXcQ'))
        ->toThrow(InvalidEmbedException::class, 'not allowlisted');

    $hostResolver = new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            if ($provider !== 'youtube') {
                throw InvalidEmbedException::disallowedProvider($provider);
            }

            return array_map(
                static fn (mixed $value): bool|float|int|string|null => is_scalar($value) || $value === null ? $value : null,
                $params,
            );
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return ['provider' => $provider, 'reference' => $reference, 'params' => $params];
        }
    };

    $guardedEmbedDef = new EmbedBlockDefinition($hostResolver, $guard);

    expect(fn () => $guardedEmbedDef->validatePayload([
        'provider' => 'youtube',
        'reference' => '<script>alert(1)</script>',
        'params' => [],
    ]))->toThrow(InvalidEmbedException::class, 'Unsafe embed payload');

    expect(fn () => $guardedEmbedDef->validatePayload([
        'provider' => 'youtube',
        'reference' => 'javascript:alert(1)',
        'params' => [],
    ]))->toThrow(InvalidEmbedException::class, 'Unsafe embed payload');

    expect(fn () => $guardedEmbedDef->validatePayload([
        'provider' => 'youtube',
        'reference' => "abc\x00def",
        'params' => [],
    ]))->toThrow(InvalidEmbedException::class, 'Unsafe embed payload');

    expect(fn () => $guardedEmbedDef->validatePayload([
        'provider' => 'youtube',
        'reference' => 'valid-id',
        'params' => ['html' => '<iframe src="https://evil.test"></iframe>'],
    ]))->toThrow(InvalidEmbedException::class, 'Unsafe embed payload');

    expect(fn () => $guardedEmbedDef->validatePayload([
        'provider' => 'youtube',
        'reference' => 'valid-id',
        'params' => ['nested' => ['not' => 'scalar']],
    ]))->toThrow(InvalidEmbedException::class, 'Invalid embed parameters');

    expect(fn () => $guardedEmbedDef->validatePayload([
        'provider' => 'youtube',
        'reference' => 'valid-id',
        'params' => [0 => 'numeric-key'],
    ]))->toThrow(InvalidEmbedException::class, 'Invalid embed parameters');

    $validated = $guardedEmbedDef->validatePayload([
        'provider' => 'youtube',
        'reference' => 'dQw4w9WgXcQ',
        'params' => ['autoplay' => false, 'start' => 15, 'title' => 'Demo video'],
    ]);

    expect($validated)->toBe([
        'provider' => 'youtube',
        'reference' => 'dQw4w9WgXcQ',
        'params' => ['autoplay' => false, 'start' => 15, 'title' => 'Demo video'],
    ]);
});
