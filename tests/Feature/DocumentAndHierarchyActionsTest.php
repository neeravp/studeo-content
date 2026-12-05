<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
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
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Data\CreateSectionInput;
use Studeo\Content\Data\ReorderArticlesInput;
use Studeo\Content\Data\ReorderBlocksInput;
use Studeo\Content\Data\ReorderListItemsInput;
use Studeo\Content\Data\ReorderSectionsInput;
use Studeo\Content\Data\UpdateArticleInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Data\UpdateListItemInput;
use Studeo\Content\Data\UpdateSectionInput;
use Studeo\Content\Data\UploadContentMediaInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Exceptions\DuplicateKeyException;
use Studeo\Content\Exceptions\InvalidHierarchyException;
use Studeo\Content\Exceptions\StateConflictException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Support\DenyAllContentAuthorizer;

function allowAllContentAbilities(): void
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
function allowOnlyContentAbilities(array $abilities): void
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
function allOtherContentAbilities(ContentAbility $excluded): array
{
    return array_values(array_filter(
        ContentAbility::cases(),
        static fn (ContentAbility $ability): bool => $ability !== $excluded,
    ));
}

it('fails closed on every Cycle 3 Action when ContentAuthorizer denies or lacks the exact ability', function (): void {
    $document = Document::factory()->create();
    $section = Section::factory()->create(['document_id' => $document->id]);
    $article = Article::factory()->create(['section_id' => $section->id]);
    $block = Block::factory()->ofType('text')->create(['article_id' => $article->id]);
    $listParentBlock = Block::factory()->ofType('list')->create(['article_id' => $article->id, 'position' => 1]);
    $listBlock = ListBlock::factory()->create(['block_id' => $listParentBlock->id]);
    $listItem = ListItem::factory()->create(['list_block_id' => $listBlock->id]);

    $cases = [
        [ContentAbility::DocumentCreate, static fn (): mixed => app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated(['documentable_type' => 'page', 'documentable_id' => '1']), 'actor-1')],
        [ContentAbility::DocumentDelete, static fn (): mixed => app(DeleteDocumentAction::class)($document, 'actor-1')],
        [ContentAbility::SectionCreate, static fn (): mixed => app(CreateSectionAction::class)($document, CreateSectionInput::fromValidated([]), 'actor-1')],
        [ContentAbility::SectionUpdate, static fn (): mixed => app(UpdateSectionAction::class)($section, UpdateSectionInput::fromValidated(['heading' => 'New']), 'actor-1')],
        [ContentAbility::SectionReorder, static fn (): mixed => app(ReorderSectionsAction::class)($document, ReorderSectionsInput::fromValidated(['section_ids' => [$section->id]]), 'actor-1')],
        [ContentAbility::SectionDelete, static fn (): mixed => app(DeleteSectionAction::class)($section, 'actor-1')],
        [ContentAbility::ArticleCreate, static fn (): mixed => app(CreateArticleAction::class)($section, CreateArticleInput::fromValidated([]), 'actor-1')],
        [ContentAbility::ArticleUpdate, static fn (): mixed => app(UpdateArticleAction::class)($article, UpdateArticleInput::fromValidated(['heading' => 'New']), 'actor-1')],
        [ContentAbility::ArticleReorder, static fn (): mixed => app(ReorderArticlesAction::class)($section, ReorderArticlesInput::fromValidated(['article_ids' => [$article->id]]), 'actor-1')],
        [ContentAbility::ArticleDelete, static fn (): mixed => app(DeleteArticleAction::class)($article, 'actor-1')],
        [ContentAbility::BlockCreate, static fn (): mixed => app(CreateBlockAction::class)($article, CreateBlockInput::fromValidated(['type' => 'text', 'payload' => ['content' => 'Hi']]), 'actor-1')],
        [ContentAbility::BlockUpdate, static fn (): mixed => app(UpdateBlockAction::class)($block, UpdateBlockInput::fromValidated(['is_visible' => false]), 'actor-1')],
        [ContentAbility::BlockReorder, static fn (): mixed => app(ReorderBlocksAction::class)($article, ReorderBlocksInput::fromValidated(['slot' => 'default', 'block_ids' => [$block->id]]), 'actor-1')],
        [ContentAbility::BlockDelete, static fn (): mixed => app(DeleteBlockAction::class)($block, 'actor-1')],
        [ContentAbility::BlockUpdate, static fn (): mixed => app(CreateListItemAction::class)($listBlock, CreateListItemInput::fromValidated(['label' => 'Item']), 'actor-1')],
        [ContentAbility::BlockUpdate, static fn (): mixed => app(UpdateListItemAction::class)($listItem, UpdateListItemInput::fromValidated(['label' => 'Edited']), 'actor-1')],
        [ContentAbility::BlockUpdate, static fn (): mixed => app(ReorderListItemsAction::class)($listBlock, ReorderListItemsInput::fromValidated(['item_ids' => [$listItem->id]]), 'actor-1')],
        [ContentAbility::BlockUpdate, static fn (): mixed => app(DeleteListItemAction::class)($listItem, 'actor-1')],
        [ContentAbility::MediaUpload, static fn (): mixed => app(UploadContentMediaAction::class)(UploadContentMediaInput::fromValidated(['source' => 'invalid']), 'actor-1')],
    ];

    foreach ($cases as [$ability, $invoke]) {
        expect($invoke)->toThrow(AuthorizationException::class);
    }

    try {
        foreach ($cases as [$ability, $invoke]) {
            allowOnlyContentAbilities(allOtherContentAbilities($ability));
            expect($invoke)->toThrow(AuthorizationException::class);
        }
    } finally {
        app()->bind(ContentAuthorizer::class, DenyAllContentAuthorizer::class);
    }
});

it('creates and deletes documents while enforcing per-state uniqueness and input validation', function (): void {
    allowAllContentAbilities();

    $create = app(CreateDocumentAction::class);
    $delete = app(DeleteDocumentAction::class);

    expect(fn () => $create(CreateDocumentInput::fromValidated(['documentable_type' => '', 'documentable_id' => '1']), 'actor-1'))
        ->toThrow(ValidationException::class);

    $published = $create(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'home',
        'state' => DocumentState::Published,
        'blueprint_key' => 'landing',
    ]), 'actor-1');

    expect($published->state)->toBe(DocumentState::Published)
        ->and($published->version)->toBe(1)
        ->and($published->blueprint_key)->toBe('landing')
        ->and($published->published_at)->not->toBeNull();

    $draft = $create(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'home',
        'state' => 'draft',
        'published_at' => now(),
    ]), 'actor-1');

    expect($draft->state)->toBe(DocumentState::Draft)
        ->and($draft->published_at)->toBeNull();

    expect(fn () => $create(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'home',
        'state' => 'published',
    ]), 'actor-1'))->toThrow(StateConflictException::class, 'published document already exists');

    Section::factory()->create(['document_id' => $published->id]);

    expect($delete($published, 'actor-1'))->toBeTrue()
        ->and(Document::query()->find($published->id))->toBeNull()
        ->and(Section::query()->where('document_id', $published->id)->count())->toBe(0)
        ->and($delete($published, 'actor-1'))->toBeFalse();
});

it('manages sections with dense positioning, parent-scoped keys, capabilities, and version bumps', function (): void {
    allowAllContentAbilities();

    $docA = Document::factory()->create(['version' => 1]);
    $docB = Document::factory()->create(['version' => 1]);

    $create = app(CreateSectionAction::class);
    $update = app(UpdateSectionAction::class);
    $reorder = app(ReorderSectionsAction::class);
    $delete = app(DeleteSectionAction::class);

    $s1 = $create($docA, CreateSectionInput::fromValidated(['key' => 'hero', 'heading' => 'Hero']), 'actor-1');
    $s2 = $create($docA, CreateSectionInput::fromValidated(['key' => 'features', 'heading' => 'Features']), 'actor-1');
    $s0 = $create($docA, CreateSectionInput::fromValidated(['position' => 0, 'heading' => 'Banner']), 'actor-1');
    $sClamped = $create($docA, CreateSectionInput::fromValidated(['position' => 99, 'heading' => 'Footer']), 'actor-1');

    expect([$s0->fresh()?->position, $s1->fresh()?->position, $s2->fresh()?->position, $sClamped->fresh()?->position])
        ->toBe([0, 1, 2, 3])
        ->and($docA->fresh()?->version)->toBe(5);

    // Same key in different document succeeds; duplicate key in same document fails; multiple null keys succeed.
    $otherDocHero = $create($docB, CreateSectionInput::fromValidated(['key' => 'hero']), 'actor-1');
    expect($otherDocHero->key)->toBe('hero')
        ->and(fn () => $create($docA, CreateSectionInput::fromValidated(['key' => 'hero']), 'actor-1'))
        ->toThrow(DuplicateKeyException::class)
        ->and(fn () => $create($docA, CreateSectionInput::fromValidated(['key' => 'Bad.Key']), 'actor-1'))
        ->toThrow(ValidationException::class);

    // Locked capabilities block structural mutations and variant changes while allowing content edits.
    $locked = ContentCapabilities::locked();
    expect(fn () => $create($docA, CreateSectionInput::fromValidated([]), 'actor-1', $locked))
        ->toThrow(CapabilityViolationException::class)
        ->and(fn () => $reorder($docA, ReorderSectionsInput::fromValidated(['section_ids' => [$sClamped->id, $s0->id, $s1->id, $s2->id]]), 'actor-1', $locked))
        ->toThrow(CapabilityViolationException::class)
        ->and(fn () => $delete($sClamped, 'actor-1', $locked))
        ->toThrow(CapabilityViolationException::class)
        ->and(fn () => $update($s1, UpdateSectionInput::fromValidated(['variant' => 'dark']), 'actor-1', $locked))
        ->toThrow(CapabilityViolationException::class);

    $updatedHero = $update($s1, UpdateSectionInput::fromValidated(['heading' => 'Hero Updated']), 'actor-1', $locked);
    expect($updatedHero->heading)->toBe('Hero Updated')
        ->and($docA->fresh()?->version)->toBe(6);

    expect(fn () => $update($s1, UpdateSectionInput::fromValidated(['heading' => 'Blocked']), 'actor-1', ContentCapabilities::locked(canEditContent: false)))
        ->toThrow(CapabilityViolationException::class);

    // Allowlisted variants enforced on create & update.
    $variantPolicy = ContentCapabilities::freeform(allowedVariants: ['surface', 'accent']);
    expect(fn () => $create($docA, CreateSectionInput::fromValidated(['variant' => 'forbidden']), 'actor-1', $variantPolicy))
        ->toThrow(CapabilityViolationException::class)
        ->and(fn () => $update($s1, UpdateSectionInput::fromValidated(['variant' => 'forbidden']), 'actor-1', $variantPolicy))
        ->toThrow(CapabilityViolationException::class);

    // Reorder checks foreign/duplicate/missing IDs and skips no-op order without incrementing version.
    expect(fn () => $reorder($docA, ReorderSectionsInput::fromValidated(['section_ids' => [$s0->id, $s1->id, $s2->id, $otherDocHero->id]]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class)
        ->and(fn () => $reorder($docA, ReorderSectionsInput::fromValidated(['section_ids' => [$s0->id, $s0->id, $s1->id, $s2->id]]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class)
        ->and(fn () => $reorder($docA, ReorderSectionsInput::fromValidated(['section_ids' => [$s0->id, $s1->id]]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class);

    $sameOrder = $reorder($docA, ReorderSectionsInput::fromValidated(['section_ids' => [$s0->id, $s1->id, $s2->id, $sClamped->id]]), 'actor-1');
    expect($sameOrder)->toBeFalse()
        ->and($docA->fresh()?->version)->toBe(6);

    $changedOrder = $reorder($docA, ReorderSectionsInput::fromValidated(['section_ids' => [$s2->id, $s0->id, $sClamped->id, $s1->id]]), 'actor-1');
    expect($changedOrder)->toBeTrue()
        ->and($docA->fresh()?->version)->toBe(7)
        ->and(Section::query()->where('document_id', $docA->id)->ordered()->pluck('id')->all())
        ->toBe([$s2->id, $s0->id, $sClamped->id, $s1->id]);

    expect($delete($s0, 'actor-1'))->toBeTrue()
        ->and(Section::query()->where('document_id', $docA->id)->ordered()->pluck('position')->all())->toBe([0, 1, 2])
        ->and($docA->fresh()?->version)->toBe(8);
});

it('manages articles with repeatable min/max bounds, layout allowlists, and dense ordering', function (): void {
    allowAllContentAbilities();

    $document = Document::factory()->create(['version' => 1]);
    $section = Section::factory()->create(['document_id' => $document->id]);

    $create = app(CreateArticleAction::class);
    $update = app(UpdateArticleAction::class);
    $reorder = app(ReorderArticlesAction::class);
    $delete = app(DeleteArticleAction::class);

    $repeatable = ContentCapabilities::repeatableArticles(minArticles: 1, maxArticles: 2, allowedLayouts: ['card', 'feature'], allowedVariants: ['light']);

    $a1 = $create($section, CreateArticleInput::fromValidated(['key' => 'first', 'layout' => 'card', 'heading' => 'First']), 'actor-1', $repeatable);
    $a2 = $create($section, CreateArticleInput::fromValidated(['key' => 'second', 'layout' => 'feature', 'variant' => 'light']), 'actor-1', $repeatable);

    expect(fn () => $create($section, CreateArticleInput::fromValidated(['layout' => 'card']), 'actor-1', $repeatable))
        ->toThrow(CapabilityViolationException::class, 'between 1 and 2')
        ->and(fn () => $create($section, CreateArticleInput::fromValidated(['key' => 'first', 'layout' => 'card']), 'actor-1'))
        ->toThrow(DuplicateKeyException::class)
        ->and(fn () => $create($section, CreateArticleInput::fromValidated(['layout' => 'grid']), 'actor-1', $repeatable))
        ->toThrow(CapabilityViolationException::class, 'layout [grid]');

    // Repeatable policy blocks changing layout, allows heading/content edit and reordering.
    expect(fn () => $update($a1, UpdateArticleInput::fromValidated(['layout' => 'feature']), 'actor-1', $repeatable))
        ->toThrow(CapabilityViolationException::class)
        ->and(fn () => $update($a1, UpdateArticleInput::fromValidated(['layout' => null]), 'actor-1'))
        ->toThrow(ValidationException::class);

    $updated = $update($a1, UpdateArticleInput::fromValidated(['heading' => 'First Card']), 'actor-1', $repeatable);
    expect($updated->layout)->toBe('card')
        ->and($updated->heading)->toBe('First Card');

    expect($reorder($section, ReorderArticlesInput::fromValidated(['article_ids' => [$a2->id, $a1->id]]), 'actor-1', $repeatable))
        ->toBeTrue()
        ->and(Article::query()->where('section_id', $section->id)->ordered()->pluck('id')->all())
        ->toBe([$a2->id, $a1->id]);

    expect($delete($a2, 'actor-1', $repeatable))->toBeTrue()
        ->and($a1->fresh()?->position)->toBe(0);

    // Deleting below minArticles = 1 is blocked.
    expect(fn () => $delete($a1, 'actor-1', $repeatable))
        ->toThrow(CapabilityViolationException::class, 'between 1 and 2');
});

it('reorders blocks within a slot and atomically across slots while compacting source slots', function (): void {
    allowAllContentAbilities();

    $document = Document::factory()->create(['version' => 1]);
    $section = Section::factory()->create(['document_id' => $document->id]);
    $article = Article::factory()->create(['section_id' => $section->id]);
    $otherArticle = Article::factory()->create(['section_id' => $section->id]);

    $createBlock = app(CreateBlockAction::class);
    $reorderBlocks = app(ReorderBlocksAction::class);

    $c1a = $createBlock($article, CreateBlockInput::fromValidated(['type' => 'text', 'slot' => 'col_1', 'payload' => ['content' => '1A']]), 'actor-1');
    $c1b = $createBlock($article, CreateBlockInput::fromValidated(['type' => 'text', 'slot' => 'col_1', 'payload' => ['content' => '1B']]), 'actor-1');
    $c2a = $createBlock($article, CreateBlockInput::fromValidated(['type' => 'text', 'slot' => 'col_2', 'payload' => ['content' => '2A']]), 'actor-1');
    $foreign = $createBlock($otherArticle, CreateBlockInput::fromValidated(['type' => 'text', 'slot' => 'col_2', 'payload' => ['content' => 'Other']]), 'actor-1');

    // No-op reorder in col_1 keeps version unchanged.
    $versionBeforeNoOp = $document->fresh()?->version;
    expect($reorderBlocks($article, ReorderBlocksInput::fromValidated(['slot' => 'col_1', 'block_ids' => [$c1a->id, $c1b->id]]), 'actor-1'))
        ->toBeFalse()
        ->and($document->fresh()?->version)->toBe($versionBeforeNoOp);

    // Rejects omitting an existing target-slot block, duplicates, foreign blocks, or invalid slot names.
    expect(fn () => $reorderBlocks($article, ReorderBlocksInput::fromValidated(['slot' => 'col_2', 'block_ids' => [$c1a->id]]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class)
        ->and(fn () => $reorderBlocks($article, ReorderBlocksInput::fromValidated(['slot' => 'col_2', 'block_ids' => [$c2a->id, $c2a->id]]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class)
        ->and(fn () => $reorderBlocks($article, ReorderBlocksInput::fromValidated(['slot' => 'col_2', 'block_ids' => [$c2a->id, $foreign->id]]), 'actor-1'))
        ->toThrow(InvalidHierarchyException::class)
        ->and(fn () => $reorderBlocks($article, ReorderBlocksInput::fromValidated(['slot' => 'Bad Slot', 'block_ids' => [$c2a->id]]), 'actor-1'))
        ->toThrow(ValidationException::class);

    // Move c1a from col_1 into col_2 ahead of c2a; col_1 must compact remaining c1b to position 0.
    expect($reorderBlocks($article, ReorderBlocksInput::fromValidated(['slot' => 'col_2', 'block_ids' => [$c1a->id, $c2a->id]]), 'actor-1'))
        ->toBeTrue();

    expect($c1a->fresh()?->slot)->toBe('col_2')
        ->and($c1a->fresh()?->position)->toBe(0)
        ->and($c2a->fresh()?->slot)->toBe('col_2')
        ->and($c2a->fresh()?->position)->toBe(1)
        ->and($c1b->fresh()?->slot)->toBe('col_1')
        ->and($c1b->fresh()?->position)->toBe(0)
        ->and($document->fresh()?->version)->toBe(($versionBeforeNoOp ?? 0) + 1);

    // Move c2a into an empty slot 'sidebar'.
    expect($reorderBlocks($article, ReorderBlocksInput::fromValidated(['slot' => 'sidebar', 'block_ids' => [$c2a->id]]), 'actor-1'))
        ->toBeTrue()
        ->and($c2a->fresh()?->slot)->toBe('sidebar')
        ->and($c2a->fresh()?->position)->toBe(0)
        ->and($c1a->fresh()?->slot)->toBe('col_2')
        ->and($c1a->fresh()?->position)->toBe(0);
});
