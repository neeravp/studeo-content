<?php

declare(strict_types=1);

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\DeleteArticleAction;
use Studeo\Content\Actions\StampRepeatableArticleAction;
use Studeo\Content\Actions\SyncDocumentBlueprintAction;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\StampRepeatableArticleInput;
use Studeo\Content\Data\SyncDocumentBlueprintInput;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Events\RepeatableArticleStamped;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Exceptions\DuplicateKeyException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Section;
use Studeo\Content\Queries\GetPublishedDocumentViewQuery;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Services\DocumentViewCache;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;
use Studeo\Content\Support\DenyAllContentAuthorizer;

function allowAllCycle6StampAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

it('stamps repeatable articles with starter blocks, enforces bounds and capabilities, and invalidates cache', function (): void {
    allowAllCycle6StampAbilities();

    $blueprint = DocumentBlueprint::make('team.page')
        ->section('hero', static function (SectionBlueprint $section): void {
            $section->article('intro', static function (ArticleBlueprint $article): void {
                $article->text('headline', ['content' => 'Fixed hero']);
            });
        })
        ->section('members', static function (SectionBlueprint $section): void {
            $section->repeatableArticle(static function (ArticleBlueprint $article): void {
                $article
                    ->layout('profile_card')
                    ->heading('New Team Member')
                    ->text('bio', ['content' => 'Write biography'])
                    ->image('avatar', ['media_ref' => null, 'alt_text' => 'Portrait'])
                    ->list('links', ['variant' => 'bullet', 'items' => [['label' => 'Profile', 'url' => 'https://example.com']]]);
            }, min: 1, max: 2);
        });

    app(BlueprintRegistry::class)->register($blueprint);

    $document = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'page',
        'documentable_id' => 'team-1',
        'state' => DocumentState::Published,
    ]), 'actor-1');

    app(SyncDocumentBlueprintAction::class)(
        $document,
        SyncDocumentBlueprintInput::fromValidated(['blueprint_key' => 'team.page']),
        'actor-1',
    );

    $heroSection = Section::query()->where('document_id', $document->id)->where('key', 'hero')->firstOrFail();
    $membersSection = Section::query()->where('document_id', $document->id)->where('key', 'members')->firstOrFail();
    $sectionCapabilities = $blueprint->findSection('members')?->resolvedCapabilities($blueprint->getCapabilities());

    // Fail-closed authorization check.
    app()->bind(ContentAuthorizer::class, DenyAllContentAuthorizer::class);
    expect(static fn (): Article => app(StampRepeatableArticleAction::class)(
        $membersSection,
        StampRepeatableArticleInput::fromValidated(['key' => 'alice']),
        'actor-1',
    ))->toThrow(AuthorizationException::class);

    allowAllCycle6StampAbilities();

    // Non-repeatable section must reject stamping even when freeform capabilities are supplied.
    expect(static fn (): Article => app(StampRepeatableArticleAction::class)(
        $heroSection,
        StampRepeatableArticleInput::fromValidated(['key' => 'extra']),
        'actor-1',
    ))->toThrow(CapabilityViolationException::class)
        ->and(static fn (): Article => app(StampRepeatableArticleAction::class)(
            $heroSection,
            StampRepeatableArticleInput::fromValidated(['key' => 'extra']),
            'actor-1',
            null,
            ContentCapabilities::freeform(),
        ))->toThrow(CapabilityViolationException::class, 'stamp_repeatable_article');

    // Warm cache prior to stamping.
    app(GetPublishedDocumentViewQuery::class)('page', 'team-1');

    Event::fake([RepeatableArticleStamped::class]);

    $stamped = app(StampRepeatableArticleAction::class)(
        $membersSection,
        StampRepeatableArticleInput::fromValidated([
            'key' => 'alice',
            'position' => 0,
            'heading' => 'Alice Founder',
        ]),
        'actor-1',
    );

    expect($stamped->key)->toBe('alice')
        ->and($stamped->position)->toBe(0)
        ->and($stamped->layout)->toBe('profile_card')
        ->and($stamped->heading)->toBe('Alice Founder')
        ->and(app(DocumentViewCache::class)->get('page', 'team-1', DocumentState::Published, false))->toBeNull();

    Event::assertDispatched(RepeatableArticleStamped::class, static fn (RepeatableArticleStamped $event): bool => $event->articleId === $stamped->id
        && $event->sectionKey === 'members'
        && $event->articleKey === 'alice'
        && $event->createdBlocks === 3);

    $view = app(GetPublishedDocumentViewQuery::class)('page', 'team-1');
    expect($view?->section('members')?->articles)->toHaveCount(2)
        ->and($view?->block('members.alice.avatar')?->image()?->mediaRef)->toBeNull()
        ->and($view?->block('members.alice.links')?->list()?->items[0]->label)->toBe('Profile');

    // Duplicate key check fails before/inside transaction; max=2 bound blocks third article.
    expect(static fn (): Article => app(StampRepeatableArticleAction::class)(
        $membersSection,
        StampRepeatableArticleInput::fromValidated(['key' => 'bob']),
        'actor-1',
    ))->toThrow(CapabilityViolationException::class);

    // Delete stamped article leaving 1 (= min), then deleting the last article fails minArticles bound!
    expect(app(DeleteArticleAction::class)($stamped, 'actor-1', $sectionCapabilities))->toBeTrue();

    $remaining = Article::query()->where('section_id', $membersSection->id)->firstOrFail();
    expect(static fn (): bool => app(DeleteArticleAction::class)($remaining, 'actor-1', $sectionCapabilities))
        ->toThrow(CapabilityViolationException::class);

    // Duplicate key rejection when room exists under max.
    app(StampRepeatableArticleAction::class)(
        $membersSection,
        StampRepeatableArticleInput::fromValidated(['key' => 'unique_one']),
        'actor-1',
    );
    expect(static fn (): Article => app(StampRepeatableArticleAction::class)(
        $membersSection,
        StampRepeatableArticleInput::fromValidated(['key' => 'unique_one']),
        'actor-1',
        null,
        null,
    ))->toThrow(CapabilityViolationException::class);

    // With higher max override, duplicate key still throws DuplicateKeyException.
    $relaxed = $sectionCapabilities?->canAddArticles
        ? ContentCapabilities::repeatableArticles(minArticles: 0, maxArticles: 5)
        : null;
    expect(static fn (): Article => app(StampRepeatableArticleAction::class)(
        $membersSection,
        StampRepeatableArticleInput::fromValidated(['key' => 'unique_one']),
        'actor-1',
        null,
        $relaxed,
    ))->toThrow(DuplicateKeyException::class);

    // Rollback suppresses RepeatableArticleStamped.
    Event::fake([RepeatableArticleStamped::class]);

    try {
        DB::transaction(static function () use ($membersSection, $relaxed): void {
            app(StampRepeatableArticleAction::class)(
                $membersSection,
                StampRepeatableArticleInput::fromValidated(['key' => 'rolled_back']),
                'actor-1',
                null,
                $relaxed,
            );

            throw new RuntimeException('Abort stamp');
        });
    } catch (RuntimeException) {
    }

    expect(Article::query()->where('key', 'rolled_back')->exists())->toBeFalse();
    Event::assertNotDispatched(RepeatableArticleStamped::class);

    $authSpy = new class implements ContentAuthorizer
    {
        public ?ContentAbility $ability = null;

        public function allows(ContentAuthorizationContext $context): bool
        {
            $this->ability = $context->ability;

            return false;
        }
    };
    app()->instance(ContentAuthorizer::class, $authSpy);

    expect(static fn (): Article => app(StampRepeatableArticleAction::class)(
        $membersSection,
        StampRepeatableArticleInput::fromValidated([]),
        'actor-1',
    ))->toThrow(AuthorizationException::class)
        ->and($authSpy->ability)->toBe(ContentAbility::ArticleCreate);
});
