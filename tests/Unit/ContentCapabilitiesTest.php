<?php

declare(strict_types=1);

use Carbon\Carbon;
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
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Support\InputData;

it('builds freeform, locked, and repeatableArticles presets with valid bounds', function (): void {
    $freeform = ContentCapabilities::freeform(['text', 'image'], ['default', 'split'], ['hero']);
    expect($freeform->canEditContent)->toBeTrue()
        ->and($freeform->canAddSections)->toBeTrue()
        ->and($freeform->canReorderSections)->toBeTrue()
        ->and($freeform->canDeleteSections)->toBeTrue()
        ->and($freeform->canChangeSectionVariant)->toBeTrue()
        ->and($freeform->canAddArticles)->toBeTrue()
        ->and($freeform->canReorderArticles)->toBeTrue()
        ->and($freeform->canDeleteArticles)->toBeTrue()
        ->and($freeform->canChangeArticleLayout)->toBeTrue()
        ->and($freeform->canAddBlocks)->toBeTrue()
        ->and($freeform->canReorderBlocks)->toBeTrue()
        ->and($freeform->canDeleteBlocks)->toBeTrue()
        ->and($freeform->allowedBlockTypes)->toBe(['text', 'image'])
        ->and($freeform->allowedLayouts)->toBe(['default', 'split'])
        ->and($freeform->allowedVariants)->toBe(['hero'])
        ->and($freeform->minArticles)->toBeNull()
        ->and($freeform->maxArticles)->toBeNull();

    $lockedEditable = ContentCapabilities::locked();
    expect($lockedEditable->canEditContent)->toBeTrue()
        ->and($lockedEditable->canAddSections)->toBeFalse()
        ->and($lockedEditable->canReorderSections)->toBeFalse()
        ->and($lockedEditable->canDeleteSections)->toBeFalse()
        ->and($lockedEditable->canChangeSectionVariant)->toBeFalse()
        ->and($lockedEditable->canAddArticles)->toBeFalse()
        ->and($lockedEditable->canReorderArticles)->toBeFalse()
        ->and($lockedEditable->canDeleteArticles)->toBeFalse()
        ->and($lockedEditable->canChangeArticleLayout)->toBeFalse()
        ->and($lockedEditable->canAddBlocks)->toBeFalse()
        ->and($lockedEditable->canReorderBlocks)->toBeFalse()
        ->and($lockedEditable->canDeleteBlocks)->toBeFalse();

    $lockedReadOnly = ContentCapabilities::locked(canEditContent: false);
    expect($lockedReadOnly->canEditContent)->toBeFalse();

    $repeatable = ContentCapabilities::repeatableArticles(minArticles: 1, maxArticles: 4, allowedLayouts: ['card'], allowedVariants: ['muted']);
    expect($repeatable->canEditContent)->toBeTrue()
        ->and($repeatable->canAddSections)->toBeFalse()
        ->and($repeatable->canReorderSections)->toBeFalse()
        ->and($repeatable->canDeleteSections)->toBeFalse()
        ->and($repeatable->canChangeSectionVariant)->toBeFalse()
        ->and($repeatable->canAddArticles)->toBeTrue()
        ->and($repeatable->canReorderArticles)->toBeTrue()
        ->and($repeatable->canDeleteArticles)->toBeTrue()
        ->and($repeatable->canChangeArticleLayout)->toBeFalse()
        ->and($repeatable->canAddBlocks)->toBeFalse()
        ->and($repeatable->canReorderBlocks)->toBeFalse()
        ->and($repeatable->canDeleteBlocks)->toBeFalse()
        ->and($repeatable->minArticles)->toBe(1)
        ->and($repeatable->maxArticles)->toBe(4)
        ->and($repeatable->allowedLayouts)->toBe(['card'])
        ->and($repeatable->allowedVariants)->toBe(['muted']);
});

it('rejects invalid min and max article bounds in ContentCapabilities constructor', function (): void {
    expect(fn (): ContentCapabilities => new ContentCapabilities(minArticles: -1))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn (): ContentCapabilities => new ContentCapabilities(maxArticles: -1))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn (): ContentCapabilities => new ContentCapabilities(minArticles: 5, maxArticles: 2))
        ->toThrow(InvalidArgumentException::class);
});

it('enforces granular boolean capability flags, article bounds, and allowlists', function (): void {
    $freeform = ContentCapabilities::freeform();
    $freeform->assertCanEditContent();
    $freeform->assertCanAddSections();
    $freeform->assertCanReorderSections();
    $freeform->assertCanDeleteSections();
    $freeform->assertCanChangeSectionVariant();
    $freeform->assertCanAddArticles(10);
    $freeform->assertCanReorderArticles();
    $freeform->assertCanDeleteArticles(1);
    $freeform->assertCanChangeArticleLayout();
    $freeform->assertCanAddBlocks();
    $freeform->assertCanReorderBlocks();
    $freeform->assertCanDeleteBlocks();
    $freeform->assertBlockTypeAllowed('custom_stat');
    $freeform->assertLayoutAllowed('anything');
    $freeform->assertVariantAllowed(null);
    $freeform->assertVariantAllowed('anything');

    $locked = ContentCapabilities::locked(canEditContent: false);

    foreach ([
        static fn () => $locked->assertCanEditContent(),
        static fn () => $locked->assertCanAddSections(),
        static fn () => $locked->assertCanReorderSections(),
        static fn () => $locked->assertCanDeleteSections(),
        static fn () => $locked->assertCanChangeSectionVariant(),
        static fn () => $locked->assertCanAddArticles(),
        static fn () => $locked->assertCanReorderArticles(),
        static fn () => $locked->assertCanDeleteArticles(),
        static fn () => $locked->assertCanChangeArticleLayout(),
        static fn () => $locked->assertCanAddBlocks(),
        static fn () => $locked->assertCanReorderBlocks(),
        static fn () => $locked->assertCanDeleteBlocks(),
    ] as $check) {
        expect($check)->toThrow(CapabilityViolationException::class);
    }

    $bounded = ContentCapabilities::repeatableArticles(minArticles: 2, maxArticles: 3, allowedLayouts: ['card'], allowedVariants: ['accent']);
    $bounded->assertCanAddArticles(2);
    $bounded->assertCanDeleteArticles(3);
    $bounded->assertLayoutAllowed('card');
    $bounded->assertVariantAllowed(null);
    $bounded->assertVariantAllowed('accent');

    expect(fn () => $bounded->assertCanAddArticles(3))
        ->toThrow(CapabilityViolationException::class, 'between 2 and 3')
        ->and(fn () => $bounded->assertCanDeleteArticles(2))
        ->toThrow(CapabilityViolationException::class, 'between 2 and 3')
        ->and(fn () => $bounded->assertLayoutAllowed('split'))
        ->toThrow(CapabilityViolationException::class, 'layout [split]')
        ->and(fn () => $bounded->assertVariantAllowed('hero'))
        ->toThrow(CapabilityViolationException::class, 'variant [hero]');

    $strictTypes = new ContentCapabilities(allowedBlockTypes: ['text', 'cta']);
    $strictTypes->assertBlockTypeAllowed('text');
    expect(fn () => $strictTypes->assertBlockTypeAllowed('image'))
        ->toThrow(CapabilityViolationException::class, 'block type [image]');

    $emptyAllowlist = new ContentCapabilities(allowedBlockTypes: []);
    expect(fn () => $emptyAllowlist->assertBlockTypeAllowed('text'))
        ->toThrow(CapabilityViolationException::class, 'block type [text]');

    $minOnly = ContentCapabilities::repeatableArticles(minArticles: 1);
    expect(fn () => $minOnly->assertCanDeleteArticles(1))
        ->toThrow(CapabilityViolationException::class, 'at least 1');
});

it('hydrates all Cycle 3 Input DTOs cleanly and tracks partial update field presence', function (): void {
    $docInput = CreateDocumentInput::fromValidated([
        'documentable_type' => ' page ',
        'documentable_id' => 42,
        'state' => 'draft',
        'blueprint_key' => 'landing',
        'published_at' => '2026-11-23T10:00:00Z',
    ]);

    expect($docInput)->toBeInstanceOf(InputData::class)
        ->and($docInput->documentable_type)->toBe('page')
        ->and($docInput->documentable_id)->toBe('42')
        ->and($docInput->state)->toBe(DocumentState::Draft)
        ->and($docInput->blueprint_key)->toBe('landing')
        ->and($docInput->published_at)->toBeInstanceOf(Carbon::class);

    $sectionCreate = CreateSectionInput::fromValidated(['key' => 'hero', 'heading' => 'Welcome', 'is_visible' => false]);
    expect($sectionCreate->key)->toBe('hero')
        ->and($sectionCreate->position)->toBeNull()
        ->and($sectionCreate->is_visible)->toBeFalse();

    $sectionUpdate = UpdateSectionInput::fromValidated(['heading' => 'Updated', 'variant' => null]);
    expect($sectionUpdate->has('heading'))->toBeTrue()
        ->and($sectionUpdate->has('variant'))->toBeTrue()
        ->and($sectionUpdate->has('eyebrow'))->toBeFalse()
        ->and(array_key_exists('providedFields', $sectionUpdate->toArray()))->toBeFalse();

    $articleUpdate = UpdateArticleInput::fromValidated(['layout' => 'split']);
    expect($articleUpdate->has('layout'))->toBeTrue()
        ->and($articleUpdate->has('key'))->toBeFalse();

    $blockCreate = CreateBlockInput::fromValidated([
        'type' => 'text',
        'slot' => 'col_1',
        'payload' => ['content' => 'Hello'],
    ]);
    expect($blockCreate->type)->toBe('text')
        ->and($blockCreate->slot)->toBe('col_1')
        ->and($blockCreate->payload)->toBe(['content' => 'Hello']);

    $blockUpdate = UpdateBlockInput::fromValidated(['is_visible' => false]);
    expect($blockUpdate->has('is_visible'))->toBeTrue()
        ->and($blockUpdate->has('payload'))->toBeFalse()
        ->and($blockUpdate->is_visible)->toBeFalse();

    $listItemCreate = CreateListItemInput::fromValidated(['parent_id' => '7', 'position' => '0', 'label' => 'First']);
    expect($listItemCreate->parent_id)->toBe(7)
        ->and($listItemCreate->position)->toBe(0)
        ->and($listItemCreate->label)->toBe('First');

    $listItemUpdate = UpdateListItemInput::fromValidated(['parent_id' => null]);
    expect($listItemUpdate->has('parent_id'))->toBeTrue()
        ->and($listItemUpdate->has('label'))->toBeFalse()
        ->and($listItemUpdate->parent_id)->toBeNull();

    expect(ReorderSectionsInput::fromValidated(['section_ids' => ['3', 1, 'bad']])->section_ids)->toBe([3, 1, -1])
        ->and(ReorderArticlesInput::fromValidated(['article_ids' => [2, 1]])->article_ids)->toBe([2, 1])
        ->and(ReorderBlocksInput::fromValidated(['slot' => 'media', 'block_ids' => [5, 4]])->slot)->toBe('media')
        ->and(ReorderListItemsInput::fromValidated(['parent_id' => 9, 'item_ids' => [10, 11]])->parent_id)->toBe(9);

    $uploadInput = UploadContentMediaInput::fromValidated([
        'source' => new SplFileInfo(__FILE__),
        'preset' => 'avatar',
        'documentable_type' => 'page',
        'documentable_id' => '99',
    ]);
    expect($uploadInput->source)->toBeInstanceOf(SplFileInfo::class)
        ->and($uploadInput->preset)->toBe('avatar')
        ->and($uploadInput->documentable_type)->toBe('page')
        ->and($uploadInput->documentable_id)->toBe('99');
});
