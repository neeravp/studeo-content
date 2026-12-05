<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Studeo\Content\Actions\CreateBlockAction;
use Studeo\Content\Actions\CreateListItemAction;
use Studeo\Content\Actions\DeleteBlockAction;
use Studeo\Content\Actions\DeleteListItemAction;
use Studeo\Content\Actions\ReorderListItemsAction;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Actions\UpdateListItemAction;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Contracts\EmbedResolver;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Data\ReorderListItemsInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Data\UpdateListItemInput;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\DuplicateKeyException;
use Studeo\Content\Exceptions\InvalidEmbedException;
use Studeo\Content\Exceptions\InvalidHierarchyException;
use Studeo\Content\Exceptions\UnsupportedBlockTypeException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Support\ContentCapabilities;

function allowTypedBlockActions(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

it('creates, updates, and deletes all core typed blocks plus custom registered types via BlockTypeRegistry', function (): void {
    allowTypedBlockActions();

    config()->set('content.embeds.enabled', true);
    app()->bind(EmbedResolver::class, static fn (): EmbedResolver => new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            if ($provider !== 'youtube') {
                throw InvalidEmbedException::disallowedProvider($provider);
            }

            return $params;
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return ['provider' => $provider, 'reference' => $reference, 'params' => $params];
        }
    });

    app()->forgetInstance(BlockTypeRegistry::class);

    $document = Document::factory()->create(['version' => 1]);
    $section = Section::factory()->create(['document_id' => $document->id]);
    $article = Article::factory()->create(['section_id' => $section->id]);

    $createBlock = app(CreateBlockAction::class);
    $updateBlock = app(UpdateBlockAction::class);
    $deleteBlock = app(DeleteBlockAction::class);

    // Unregistered and policy-disallowed block types fail cleanly.
    expect(fn () => $createBlock($article, CreateBlockInput::fromValidated(['type' => 'missing_type']), 'actor-1'))
        ->toThrow(UnsupportedBlockTypeException::class)
        ->and(fn () => $createBlock($article, CreateBlockInput::fromValidated(['type' => 'image']), 'actor-1', new ContentCapabilities(allowedBlockTypes: ['text'])))
        ->toThrow(CapabilityViolationException::class, 'block type [image]');

    // Text block + article-scoped unique key across slots.
    $text = $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'text',
        'slot' => 'col_1',
        'key' => 'lead',
        'payload' => ['title' => 'Heading', 'content' => '**Hello**', 'format' => TextFormat::Markdown->value],
    ]), 'actor-1');

    expect(fn () => $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'text',
        'slot' => 'col_2',
        'key' => 'lead',
        'payload' => ['content' => 'Duplicate key across slots'],
    ]), 'actor-1'))->toThrow(DuplicateKeyException::class);

    // Partial update merges with existing payload, preserving title & format.
    $updateBlock($text, UpdateBlockInput::fromValidated(['payload' => ['content' => '**Updated**']]), 'actor-1');
    expect($text->fresh()?->textBlock?->title)->toBe('Heading')
        ->and($text->fresh()?->textBlock?->format)->toBe(TextFormat::Markdown)
        ->and($text->fresh()?->textBlock?->content)->toBe('**Updated**');

    // List block.
    $list = $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'list',
        'payload' => ['title' => 'Checklist', 'variant' => 'numbered'],
    ]), 'actor-1');
    expect($list->listBlock?->title)->toBe('Checklist')
        ->and($list->listBlock?->variant)->toBe('numbered');

    // Image block + partial update preserving media_ref & focal coordinates.
    $image = $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'image',
        'payload' => ['media_ref' => 'images/hero-1', 'media_preset' => 'image', 'alt_text' => 'Hero', 'focal_x' => 30.5, 'focal_y' => 60.0],
    ]), 'actor-1');
    $updateBlock($image, UpdateBlockInput::fromValidated(['payload' => ['alt_text' => 'Updated Alt']]), 'actor-1');
    expect($image->fresh()?->imageBlock?->media_ref)->toBe('images/hero-1')
        ->and($image->fresh()?->imageBlock?->focal_x)->toBe(30.5)
        ->and($image->fresh()?->imageBlock?->alt_text)->toBe('Updated Alt');

    // CTA block.
    $cta = $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'cta',
        'payload' => ['label' => 'Apply', 'url' => 'https://example.test/apply', 'target' => CtaTarget::Blank->value],
    ]), 'actor-1');
    expect($cta->ctaBlock?->label)->toBe('Apply')
        ->and($cta->ctaBlock?->target)->toBe(CtaTarget::Blank);

    // Embed block succeeds for allowlisted provider & safe params.
    $embed = $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'embed',
        'payload' => ['provider' => 'youtube', 'reference' => 'dQw4w9WgXcQ', 'params' => ['start' => 12, 'autoplay' => false]],
    ]), 'actor-1');
    expect($embed->embedBlock?->provider)->toBe('youtube')
        ->and($embed->embedBlock?->params)->toBe(['start' => 12, 'autoplay' => false]);

    // Custom registered BlockTypeDefinition.
    $registry = app(BlockTypeRegistry::class);
    $registry->register(new class implements BlockTypeDefinition
    {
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
            return ['metric' => '0'];
        }

        public function validatePayload(array $payload): array
        {
            return ['metric' => (string) ($payload['metric'] ?? '0')];
        }

        public function persist(int $blockId, array $payload): Model
        {
            return TextBlock::query()->updateOrCreate(
                ['block_id' => $blockId],
                ['title' => 'stat_card', 'content' => (string) $payload['metric'], 'format' => TextFormat::Plain->value],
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
            return ['metric' => $typedBlock->content];
        }

        public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
        {
            return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
        }
    });

    $custom = $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'stat_card',
        'slot' => 'col_2',
        'payload' => ['metric' => '99%'],
    ]), 'actor-1');
    expect($custom->type)->toBe('stat_card')
        ->and($custom->slot)->toBe('col_2')
        ->and(TextBlock::query()->where('block_id', $custom->id)->value('content'))->toBe('99%');

    expect($deleteBlock($text, 'actor-1'))->toBeTrue()
        ->and(Block::query()->find($text->id))->toBeNull()
        ->and(TextBlock::query()->where('block_id', $text->id)->exists())->toBeFalse()
        ->and($custom->fresh()?->position)->toBe(0);
});

it('enforces EmbedBlock safety gates across CreateBlockAction and UpdateBlockAction', function (): void {
    allowTypedBlockActions();

    $document = Document::factory()->create();
    $section = Section::factory()->create(['document_id' => $document->id]);
    $article = Article::factory()->create(['section_id' => $section->id]);
    $createBlock = app(CreateBlockAction::class);
    $updateBlock = app(UpdateBlockAction::class);

    // Disabled by default -> InvalidEmbedException.
    expect(fn () => $createBlock($article, CreateBlockInput::fromValidated([
        'type' => 'embed',
        'payload' => ['provider' => 'youtube', 'reference' => 'abc'],
    ]), 'actor-1'))->toThrow(InvalidEmbedException::class, 'disabled');

    config()->set('content.embeds.enabled', true);
    app()->bind(EmbedResolver::class, static fn (): EmbedResolver => new class implements EmbedResolver
    {
        public function validate(string $provider, ?string $reference = null, array $params = []): array
        {
            if ($provider !== 'youtube') {
                throw InvalidEmbedException::disallowedProvider($provider);
            }

            return $params;
        }

        public function resolve(string $provider, ?string $reference = null, array $params = []): array
        {
            return [];
        }
    });
    app()->forgetInstance(BlockTypeRegistry::class);

    $freshCreate = app(CreateBlockAction::class);
    $freshUpdate = app(UpdateBlockAction::class);

    $embed = $freshCreate($article, CreateBlockInput::fromValidated([
        'type' => 'embed',
        'payload' => ['provider' => 'youtube', 'reference' => 'valid123', 'params' => ['muted' => true]],
    ]), 'actor-1');

    expect(fn () => $freshUpdate($embed, UpdateBlockInput::fromValidated([
        'payload' => ['reference' => '<script>alert(1)</script>'],
    ]), 'actor-1'))->toThrow(InvalidEmbedException::class, 'Unsafe embed payload');

    expect(fn () => $freshUpdate($embed, UpdateBlockInput::fromValidated([
        'payload' => ['provider' => 'vimeo'],
    ]), 'actor-1'))->toThrow(InvalidEmbedException::class, 'not allowlisted');
});

it('validates ListItem hierarchy (cross-list, self-ref, cycle, max depth) and reorders/reparents densely', function (): void {
    allowTypedBlockActions();
    config()->set('content.lists.max_depth', 3);

    $document = Document::factory()->create(['version' => 1]);
    $section = Section::factory()->create(['document_id' => $document->id]);
    $article = Article::factory()->create(['section_id' => $section->id]);

    $blockA = Block::factory()->ofType('list')->create(['article_id' => $article->id, 'position' => 0]);
    $listA = ListBlock::factory()->create(['block_id' => $blockA->id]);
    $blockB = Block::factory()->ofType('list')->create(['article_id' => $article->id, 'position' => 1]);
    $listB = ListBlock::factory()->create(['block_id' => $blockB->id]);

    $createItem = app(CreateListItemAction::class);
    $updateItem = app(UpdateListItemAction::class);
    $reorderItems = app(ReorderListItemsAction::class);
    $deleteItem = app(DeleteListItemAction::class);

    // Capabilities & unsafe URL validation.
    $lockedPolicy = ContentCapabilities::locked(canEditContent: true);
    $readOnlyPolicy = ContentCapabilities::locked(canEditContent: false);

    expect(fn () => $createItem($listA, CreateListItemInput::fromValidated(['label' => 'Bad', 'url' => 'javascript:alert(1)']), 'actor-1', $lockedPolicy))
        ->toThrow(ValidationException::class)
        ->and(fn () => $createItem($listA, CreateListItemInput::fromValidated(['label' => 'Blocked']), 'actor-1', $readOnlyPolicy))
        ->toThrow(CapabilityViolationException::class)
        ->and(fn () => $createItem($listA, CreateListItemInput::fromValidated(['parent_id' => 999999, 'label' => 'Missing']), 'actor-1'))
        ->toThrow(ContentNotFoundException::class);

    $foreignItem = $createItem($listB, CreateListItemInput::fromValidated(['label' => 'Foreign']), 'actor-1');
    $root1 = $createItem($listA, CreateListItemInput::fromValidated(['label' => 'Root 1']), 'actor-1', $lockedPolicy);
    $root2 = $createItem($listA, CreateListItemInput::fromValidated(['label' => 'Root 2']), 'actor-1', $lockedPolicy);

    // Cross-list parent rejected.
    expect(fn () => $createItem($listA, CreateListItemInput::fromValidated(['parent_id' => $foreignItem->id, 'label' => 'Cross']), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class, 'different list');

    // Depth 2 and Depth 3 succeed; Depth 4 exceeds max_depth=3.
    $child = $createItem($listA, CreateListItemInput::fromValidated(['parent_id' => $root1->id, 'label' => 'Child']), 'actor-1');
    $grandchild = $createItem($listA, CreateListItemInput::fromValidated(['parent_id' => $child->id, 'label' => 'Grandchild']), 'actor-1');

    expect(fn () => $createItem($listA, CreateListItemInput::fromValidated(['parent_id' => $grandchild->id, 'label' => 'Too Deep']), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class, 'maximum allowed depth of 3');

    // Self-parent & ancestor cycle rejected on UpdateListItemAction.
    expect(fn () => $updateItem($root1, UpdateListItemInput::fromValidated(['parent_id' => $root1->id]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class, 'itself')
        ->and(fn () => $updateItem($root1, UpdateListItemInput::fromValidated(['parent_id' => $grandchild->id]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class, 'cycle');

    // Subtree depth check: moving a 2-level subtree (root1 -> child) under a depth-2 node would reach depth 4!
    $depth2Node = $createItem($listA, CreateListItemInput::fromValidated(['parent_id' => $root2->id, 'label' => 'R2 Child']), 'actor-1');
    $deleteItem($grandchild, 'actor-1');

    expect(fn () => $updateItem($root1, UpdateListItemInput::fromValidated(['parent_id' => $depth2Node->id]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class, 'maximum allowed depth of 3');

    // Valid reparent: move child from root1 to root2, then back to root (null); verify compaction.
    $movedToRoot2 = $updateItem($child, UpdateListItemInput::fromValidated(['parent_id' => $root2->id]), 'actor-1');
    expect($movedToRoot2->parent_id)->toBe($root2->id)
        ->and($movedToRoot2->position)->toBe(1)
        ->and($depth2Node->fresh()?->position)->toBe(0);

    // Cross-parent reorder must reject moving an ancestor under its own descendant.
    expect(fn () => $reorderItems($listA, ReorderListItemsInput::fromValidated([
        'parent_id' => $movedToRoot2->id,
        'item_ids' => [$root2->id],
    ]), 'actor-1'))->toThrow(InvalidHierarchyException::class, 'cycle');

    // Reordering root items + moving depth2Node to root in one atomic reorder.
    expect($reorderItems($listA, ReorderListItemsInput::fromValidated([
        'parent_id' => null,
        'item_ids' => [$root2->id, $depth2Node->id, $root1->id],
    ]), 'actor-1'))->toBeTrue();

    expect(ListItem::query()->where('list_block_id', $listA->id)->roots()->ordered()->pluck('id')->all())
        ->toBe([$root2->id, $depth2Node->id, $root1->id])
        ->and($movedToRoot2->fresh()?->parent_id)->toBe($root2->id)
        ->and($movedToRoot2->fresh()?->position)->toBe(0);

    // Deleting root2 cascades its child and compacts remaining roots densely.
    expect($deleteItem($root2, 'actor-1'))->toBeTrue()
        ->and(ListItem::query()->find($movedToRoot2->id))->toBeNull()
        ->and(ListItem::query()->where('list_block_id', $listA->id)->roots()->ordered()->pluck('position')->all())
        ->toBe([0, 1]);
});
