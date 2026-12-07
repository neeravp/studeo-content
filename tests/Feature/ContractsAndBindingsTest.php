<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Container\Container;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Studeo\Content\ContentServiceProvider;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\ContentActorResolver;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\ContentMediaResolver;
use Studeo\Content\Contracts\ContentSanitizer;
use Studeo\Content\Contracts\ContentTextRenderer;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\MediaRequirementsData;
use Studeo\Content\Data\ResolvedMediaData;
use Studeo\Content\Data\StoredMediaData;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Http\DefaultContentActorResolver;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\DefaultContentTextRenderer;
use Studeo\Content\Services\HtmlAllowlistSanitizer;
use Studeo\Content\Services\NullContentMediaResolver;
use Studeo\Content\Services\NullEmbedResolver;
use Studeo\Content\Services\StudeoImagesMediaResolver;
use Studeo\Content\Support\DenyAllContentAuthorizer;
use Studeo\Content\Support\OutputData;

it('defines authorization context and fail-closed DenyAllContentAuthorizer', function (): void {
    $reflection = new ReflectionClass(ContentAuthorizationContext::class);

    expect($reflection->isFinal())->toBeTrue()
        ->and($reflection->isReadOnly())->toBeTrue();

    $defaultContext = new ContentAuthorizationContext('actor-1', ContentAbility::DocumentCreate);
    $subject = (object) ['document_id' => 99];
    $subjectContext = new ContentAuthorizationContext('actor-2', ContentAbility::BlockUpdate, $subject);
    $authorizer = new DenyAllContentAuthorizer;

    expect($defaultContext->actorId)->toBe('actor-1')
        ->and($defaultContext->ability)->toBe(ContentAbility::DocumentCreate)
        ->and($defaultContext->subject)->toBeNull()
        ->and($subjectContext->subject)->toBe($subject)
        ->and($authorizer)->toBeInstanceOf(ContentAuthorizer::class)
        ->and($authorizer->allows($defaultContext))->toBeFalse()
        ->and($authorizer->allows($subjectContext))->toBeFalse();
});

it('resolves scalar actor IDs safely in DefaultContentActorResolver', function (): void {
    $emptyContainer = new Container;
    $unboundResolver = new DefaultContentActorResolver($emptyContainer);

    expect($unboundResolver)->toBeInstanceOf(ContentActorResolver::class)
        ->and($unboundResolver->resolveActorId())->toBeNull();

    $wrongRequestContainer = new Container;
    $wrongRequestContainer->instance('request', 'not-a-request');
    expect((new DefaultContentActorResolver($wrongRequestContainer))->resolveActorId())->toBeNull();

    $request = Request::create('/content', 'GET');
    $request->setUserResolver(static fn (): mixed => null);
    $container = new Container;
    $container->instance('request', $request);
    $resolver = new DefaultContentActorResolver($container);
    expect($resolver->resolveActorId())->toBeNull();

    $request->setUserResolver(static fn (): object => (object) ['id' => 1]);
    expect($resolver->resolveActorId())->toBeNull();

    $request->setUserResolver(static fn (): GenericUser => new GenericUser(['id' => '   ']));
    expect($resolver->resolveActorId())->toBeNull();

    $request->setUserResolver(static fn (): GenericUser => new GenericUser(['id' => ['nested']]));
    expect($resolver->resolveActorId())->toBeNull();

    $request->setUserResolver(static fn (): GenericUser => new GenericUser(['id' => '  user-uuid-42  ']));
    expect($resolver->resolveActorId())->toBe('user-uuid-42');

    $request->setUserResolver(static fn (): GenericUser => new GenericUser(['id' => 42]));
    expect($resolver->resolveActorId())->toBe('42');
});

it('defines MediaRequirementsData, ResolvedMediaData, and StoredMediaData extending OutputData with snake_case serialization', function (): void {
    foreach ([MediaRequirementsData::class, ResolvedMediaData::class, StoredMediaData::class] as $dtoClass) {
        $reflection = new ReflectionClass($dtoClass);

        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue()
            ->and($reflection->isSubclassOf(OutputData::class))->toBeTrue()
            ->and($reflection->hasMethod('rules'))->toBeFalse();
    }

    $requirements = new MediaRequirementsData(
        maxBytes: 5_242_880,
        accept: ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
    );

    $resolved = new ResolvedMediaData(
        mediaRef: 'images/01abcdef',
        preset: 'image',
        url: 'https://cdn.example.test/images/01abcdef/1280.webp',
        srcset: 'https://cdn.example.test/images/01abcdef/640.webp 640w',
        width: 1280,
        height: null,
        mimeType: 'image/webp',
    );

    $stored = new StoredMediaData(
        mediaRef: 'images/01abcdef',
        preset: 'avatar',
        url: 'https://cdn.example.test/images/01abcdef/256.webp',
        srcset: 'https://cdn.example.test/images/01abcdef/64.webp 64w',
        width: 256,
        height: 256,
        mimeType: 'image/webp',
    );

    expect($requirements)->toBeInstanceOf(Arrayable::class)
        ->and($requirements->toArray())->toBe([
            'max_bytes' => 5_242_880,
            'accept' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
        ])
        ->and($requirements->jsonSerialize())->toBe($requirements->toArray())
        ->and($resolved)->toBeInstanceOf(Arrayable::class)
        ->and($resolved->toArray())->toBe([
            'media_ref' => 'images/01abcdef',
            'preset' => 'image',
            'url' => 'https://cdn.example.test/images/01abcdef/1280.webp',
            'srcset' => 'https://cdn.example.test/images/01abcdef/640.webp 640w',
            'width' => 1280,
            'height' => null,
            'mime_type' => 'image/webp',
        ])
        ->and($resolved->jsonSerialize())->toBe($resolved->toArray())
        ->and($stored->toArray())->toBe([
            'media_ref' => 'images/01abcdef',
            'preset' => 'avatar',
            'url' => 'https://cdn.example.test/images/01abcdef/256.webp',
            'srcset' => 'https://cdn.example.test/images/01abcdef/64.webp 64w',
            'width' => 256,
            'height' => 256,
            'mime_type' => 'image/webp',
        ]);
});

it('registers Cycle 2 defaults via bindIf and singletonIf without overwriting custom host bindings', function (): void {
    expect(app(ContentAuthorizer::class))->toBeInstanceOf(DenyAllContentAuthorizer::class)
        ->and(app(ContentActorResolver::class))->toBeInstanceOf(DefaultContentActorResolver::class)
        ->and(app(ContentSanitizer::class))->toBeInstanceOf(HtmlAllowlistSanitizer::class)
        ->and(app(ContentTextRenderer::class))->toBeInstanceOf(DefaultContentTextRenderer::class)
        ->and(app(ContentMediaResolver::class))->toBeInstanceOf(StudeoImagesMediaResolver::class)
        ->and(app(EmbedResolver::class))->toBeInstanceOf(NullEmbedResolver::class)
        ->and(app(BlockTypeRegistry::class))->toBe(app(BlockTypeRegistry::class))
        ->and(app(BlockTypeRegistry::class)->types())->toBe(['text', 'list', 'image', 'cta', 'embed']);

    $customAuthorizer = new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    };
    $customActorResolver = new class('custom-actor') implements ContentActorResolver
    {
        public function __construct(private readonly ?string $actorId) {}

        public function resolveActorId(): ?string
        {
            return $this->actorId;
        }
    };
    $customSanitizer = new class implements ContentSanitizer
    {
        public function sanitize(string $html): string
        {
            return 'custom:'.$html;
        }
    };
    $customRenderer = new class implements ContentTextRenderer
    {
        public function render(string $content, TextFormat $format): string
        {
            return 'rendered:'.$content;
        }
    };
    $customMediaResolver = new NullContentMediaResolver;
    $customEmbedResolver = new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            return [];
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return ['provider' => $provider];
        }
    };
    $customDefinition = new class implements BlockTypeDefinition
    {
        public function type(): string
        {
            return 'custom_card';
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
            return $payload;
        }

        public function persist(int $blockId, array $payload): Model
        {
            throw new BadMethodCallException('Not used in binding test.');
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
            throw new BadMethodCallException('Not used in binding test.');
        }
    };
    $customRegistry = new BlockTypeRegistry([$customDefinition]);

    app()->instance(ContentAuthorizer::class, $customAuthorizer);
    app()->instance(ContentActorResolver::class, $customActorResolver);
    app()->instance(ContentSanitizer::class, $customSanitizer);
    app()->instance(ContentTextRenderer::class, $customRenderer);
    app()->instance(ContentMediaResolver::class, $customMediaResolver);
    app()->instance(EmbedResolver::class, $customEmbedResolver);
    app()->instance(BlockTypeRegistry::class, $customRegistry);

    (new ContentServiceProvider(app()))->register();

    expect(app(ContentAuthorizer::class))->toBe($customAuthorizer)
        ->and(app(ContentActorResolver::class))->toBe($customActorResolver)
        ->and(app(ContentSanitizer::class))->toBe($customSanitizer)
        ->and(app(ContentTextRenderer::class))->toBe($customRenderer)
        ->and(app(ContentMediaResolver::class))->toBe($customMediaResolver)
        ->and(app(EmbedResolver::class))->toBe($customEmbedResolver)
        ->and(app(BlockTypeRegistry::class))->toBe($customRegistry)
        ->and(app(BlockTypeRegistry::class)->types())->toBe(['custom_card']);
});
