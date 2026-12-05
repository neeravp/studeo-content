<?php

declare(strict_types=1);

use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Exceptions\ContentException;
use Studeo\Content\Exceptions\ContentMediaException;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\DuplicateKeyException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Exceptions\InvalidEmbedException;
use Studeo\Content\Exceptions\InvalidHierarchyException;
use Studeo\Content\Exceptions\StateConflictException;
use Studeo\Content\Exceptions\UnsupportedBlockTypeException;
use Studeo\Images\Rejection;

it('defines the exact 19 canonical ContentAbility cases and values from D-C05', function (): void {
    $expected = [
        'DocumentViewDraft' => 'content.document.view_draft',
        'DocumentCreate' => 'content.document.create',
        'DocumentPublish' => 'content.document.publish',
        'DocumentDiscardDraft' => 'content.document.discard_draft',
        'DocumentDelete' => 'content.document.delete',
        'DocumentSyncBlueprint' => 'content.document.sync_blueprint',
        'SectionCreate' => 'content.section.create',
        'SectionUpdate' => 'content.section.update',
        'SectionReorder' => 'content.section.reorder',
        'SectionDelete' => 'content.section.delete',
        'ArticleCreate' => 'content.article.create',
        'ArticleUpdate' => 'content.article.update',
        'ArticleReorder' => 'content.article.reorder',
        'ArticleDelete' => 'content.article.delete',
        'BlockCreate' => 'content.block.create',
        'BlockUpdate' => 'content.block.update',
        'BlockReorder' => 'content.block.reorder',
        'BlockDelete' => 'content.block.delete',
        'MediaUpload' => 'content.media.upload',
    ];

    $actual = [];
    foreach (ContentAbility::cases() as $case) {
        $actual[$case->name] = $case->value;
    }

    expect($actual)->toBe($expected)
        ->and(ContentAbility::cases())->toHaveCount(19);
});

it('defines DocumentState, TextFormat, and CtaTarget backed enums with labels', function (): void {
    expect(array_column(DocumentState::cases(), 'value'))
        ->toBe(['published', 'draft'])
        ->and(DocumentState::Published->label())->toBe('Published')
        ->and(DocumentState::Draft->label())->toBe('Draft')
        ->and(DocumentState::labels())->toBe([
            'published' => 'Published',
            'draft' => 'Draft',
        ]);

    expect(array_column(TextFormat::cases(), 'value'))
        ->toBe(['plain', 'markdown', 'html'])
        ->and(TextFormat::Plain->label())->toBe('Plain')
        ->and(TextFormat::Markdown->label())->toBe('Markdown')
        ->and(TextFormat::Html->label())->toBe('HTML')
        ->and(TextFormat::labels())->toBe([
            'plain' => 'Plain',
            'markdown' => 'Markdown',
            'html' => 'HTML',
        ]);

    expect(array_column(CtaTarget::cases(), 'value'))
        ->toBe(['_self', '_blank'])
        ->and(CtaTarget::Self->label())->toBe('Same window')
        ->and(CtaTarget::Blank->label())->toBe('New window')
        ->and(CtaTarget::labels())->toBe([
            '_self' => 'Same window',
            '_blank' => 'New window',
        ]);
});

it('defines abstract ContentException and typed final domain exception subclasses', function (): void {
    $baseReflection = new ReflectionClass(ContentException::class);

    expect($baseReflection->isAbstract())->toBeTrue()
        ->and($baseReflection->isSubclassOf(DomainException::class))->toBeTrue();

    $subclasses = [
        InvalidHierarchyException::class,
        DuplicateKeyException::class,
        CapabilityViolationException::class,
        InvalidBlueprintException::class,
        ContentMediaException::class,
        InvalidEmbedException::class,
        StateConflictException::class,
        UnsupportedBlockTypeException::class,
        ContentNotFoundException::class,
    ];

    foreach ($subclasses as $subclass) {
        $reflection = new ReflectionClass($subclass);
        expect($reflection->isFinal())->toBeTrue()
            ->and($reflection->isSubclassOf(ContentException::class))->toBeTrue();
    }

    expect(InvalidHierarchyException::selfReference(5)->getMessage())->toContain('5')
        ->and(InvalidHierarchyException::crossListParent(5, 9)->getMessage())->toContain('5')->toContain('9')
        ->and(InvalidHierarchyException::cycleDetected(5, 9)->getMessage())->toContain('cycle')
        ->and(InvalidHierarchyException::maxDepthExceeded(5)->getMessage())->toContain('5')
        ->and(InvalidHierarchyException::mismatchedParent('block', 'document')->getMessage())->toContain('block')->toContain('document')
        ->and(DuplicateKeyException::forScope('section', 'hero')->getMessage())->toContain('section')->toContain('hero')
        ->and(CapabilityViolationException::disallowed('add_section')->getMessage())->toContain('add_section')
        ->and(CapabilityViolationException::disallowedBlockType('embed')->getMessage())->toContain('embed')
        ->and(CapabilityViolationException::disallowedLayout('split')->getMessage())->toContain('split')
        ->and(CapabilityViolationException::disallowedVariant('accent')->getMessage())->toContain('accent')
        ->and(CapabilityViolationException::articleBoundsExceeded(1, 3)->getMessage())->toContain('1')->toContain('3')
        ->and(CapabilityViolationException::articleBoundsExceeded(2, null)->getMessage())->toContain('2')
        ->and(InvalidBlueprintException::invalidKey('Bad.Key')->getMessage())->toContain('Bad.Key')
        ->and(InvalidBlueprintException::duplicateKey('section', 'hero')->getMessage())->toContain('hero')
        ->and(InvalidBlueprintException::unknownBlockType('video')->getMessage())->toContain('video')
        ->and(InvalidBlueprintException::invalidRepeatableBounds(4, 2)->getMessage())->toContain('4')->toContain('2')
        ->and(InvalidBlueprintException::invalidShape('missing sections')->getMessage())->toContain('missing sections')
        ->and(InvalidBlueprintException::unreadableSource('/path/bp.yaml', 'syntax error')->getMessage())->toContain('syntax error')
        ->and(ContentMediaException::uploadsDisabled()->getMessage())->toContain('disabled')
        ->and(ContentMediaException::storageFailed('disk full')->getMessage())->toContain('disk full')
        ->and(ContentMediaException::invalidSource('missing file')->getMessage())->toContain('missing file')
        ->and(InvalidEmbedException::embedsDisabled()->getMessage())->toContain('disabled')
        ->and(InvalidEmbedException::disallowedProvider('custom')->getMessage())->toContain('custom')
        ->and(InvalidEmbedException::unsafePayload('script tag')->getMessage())->toContain('script tag')
        ->and(InvalidEmbedException::invalidParams('nested array')->getMessage())->toContain('nested array')
        ->and(StateConflictException::documentAlreadyExists('page', '1', DocumentState::Draft)->getMessage())->toContain('draft')
        ->and(StateConflictException::draftNotFound('page', '1')->getMessage())->toContain('draft')
        ->and(StateConflictException::unexpectedState(DocumentState::Draft, DocumentState::Published)->getMessage())->toContain('draft')->toContain('published')
        ->and(UnsupportedBlockTypeException::unknown('chart')->getMessage())->toContain('chart')
        ->and(UnsupportedBlockTypeException::alreadyRegistered('text')->getMessage())->toContain('text')
        ->and(ContentNotFoundException::document()->getMessage())->toContain('document')
        ->and(ContentNotFoundException::section()->getMessage())->toContain('section')
        ->and(ContentNotFoundException::article()->getMessage())->toContain('article')
        ->and(ContentNotFoundException::block()->getMessage())->toContain('block')
        ->and(ContentNotFoundException::listItem()->getMessage())->toContain('list item')
        ->and(ContentNotFoundException::blueprint('landing')->getMessage())->toContain('landing');

    foreach (Rejection::cases() as $rejection) {
        expect(ContentMediaException::rejected($rejection))->toBeInstanceOf(ContentMediaException::class);
    }
});
