<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Actions\PromoteDraftAction;
use Studeo\Content\Actions\StampRepeatableArticleAction;
use Studeo\Content\Actions\StartDraftAction;
use Studeo\Content\Actions\SyncDocumentBlueprintAction;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Data\PromoteDraftInput;
use Studeo\Content\Data\StampRepeatableArticleInput;
use Studeo\Content\Data\StartDraftInput;
use Studeo\Content\Data\SyncDocumentBlueprintInput;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\DocumentView;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Section;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Queries\GetPublishedDocumentViewQuery;
use Studeo\Content\Services\BlockTypeRegistry;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Services\JsonBlueprintLoader;
use Studeo\Content\Services\PhpBlueprintLoader;
use Studeo\Content\Services\YamlBlueprintLoader;

function allowAllCycle6ArchetypeAbilities(): void
{
    app()->bind(ContentAuthorizer::class, static fn (): ContentAuthorizer => new class implements ContentAuthorizer
    {
        public function allows(ContentAuthorizationContext $context): bool
        {
            return true;
        }
    });
}

function registerCycle6ResourceBadgeBlock(): void
{
    app(BlockTypeRegistry::class)->register(new class implements BlockTypeDefinition
    {
        public function type(): string
        {
            return 'resource_badge';
        }

        public function modelClass(): string
        {
            return TextBlock::class;
        }

        public function defaultPayload(): array
        {
            return ['code' => 'CORE', 'tier' => 'standard'];
        }

        public function validatePayload(array $payload): array
        {
            return [
                'code' => (string) ($payload['code'] ?? 'CORE'),
                'tier' => (string) ($payload['tier'] ?? 'standard'),
            ];
        }

        public function persist(int $blockId, array $payload): Model
        {
            return TextBlock::query()->updateOrCreate(
                ['block_id' => $blockId],
                [
                    'title' => (string) $payload['code'],
                    'content' => (string) $payload['tier'],
                    'format' => TextFormat::Plain->value,
                ],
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
            return [
                'code' => $typedBlock->title ?? 'CORE',
                'tier' => $typedBlock->content,
            ];
        }

        public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
        {
            return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
        }
    });
}

it('drives fluxnrg, kjkce, and pmctquest reference archetypes end-to-end through loaders, sync, stamping, and DocumentView', function (): void {
    allowAllCycle6ArchetypeAbilities();
    app()->forgetInstance(BlockTypeRegistry::class);
    registerCycle6ResourceBadgeBlock();

    $registry = app(BlueprintRegistry::class);
    $registry->register(app(PhpBlueprintLoader::class)->load(__DIR__.'/../Fixtures/Blueprints/fluxnrg_landing.php'));
    $registry->register(app(JsonBlueprintLoader::class)->load(__DIR__.'/../Fixtures/Blueprints/kjkce_department.json'));
    $registry->register(app(YamlBlueprintLoader::class)->load(__DIR__.'/../Fixtures/Blueprints/pmctquest_tracks.yaml'));

    // 1. FluxNRG (PHP blueprint + locked document capabilities + slots + repeatable min=1).
    $fluxDoc = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'site_page',
        'documentable_id' => 'flux-home',
        'state' => DocumentState::Published,
    ]), 'admin-1');

    app(SyncDocumentBlueprintAction::class)(
        $fluxDoc,
        SyncDocumentBlueprintInput::fromValidated(['blueprint_key' => 'fluxnrg.landing']),
        'admin-1',
    );

    $fluxView = app(GetPublishedDocumentViewQuery::class)('site_page', 'flux-home');
    expect($fluxView)->toBeInstanceOf(DocumentView::class)
        ->and($fluxView?->capabilities()->canAddSections)->toBeFalse()
        ->and($fluxView?->capabilities()->canEditContent)->toBeTrue()
        ->and($fluxView?->blocksInSlot('hero.intro', 'media'))->toHaveCount(1)
        ->and($fluxView?->block('hero.intro.primary_cta')?->cta()?->label)->toBe('Request a Proposal')
        ->and($fluxView?->section('pillars')?->articles)->toHaveCount(1);

    // 2. KJKCE (JSON blueprint + nested list items + image focal point + editor edit preservation).
    $kjkDoc = app(CreateDocumentAction::class)(CreateDocumentInput::fromValidated([
        'documentable_type' => 'department',
        'documentable_id' => 'cse',
        'state' => DocumentState::Published,
    ]), 'admin-1');

    app(SyncDocumentBlueprintAction::class)(
        $kjkDoc,
        SyncDocumentBlueprintInput::fromValidated(['blueprint_key' => 'kjkce.department']),
        'admin-1',
    );

    $deanBlock = Block::query()
        ->where('key', 'dean_note')
        ->whereHas('article.section', static fn ($q) => $q->where('document_id', $kjkDoc->id))
        ->firstOrFail();

    app(UpdateBlockAction::class)(
        $deanBlock,
        UpdateBlockInput::fromValidated([
            'payload' => [
                'content' => '**Updated** department welcome.',
                'format' => TextFormat::Markdown->value,
            ],
        ]),
        'editor-1',
    );

    $kjkView = app(GetPublishedDocumentViewQuery::class)('department', 'cse');
    expect($kjkView?->block('overview.welcome.dean_note')?->text()?->renderedHtml)->toContain('<strong>Updated</strong>')
        ->and($kjkView?->block('academics.curriculum.programs')?->list()?->items[0]->children[0]->label)->toBe('Honors Research')
        ->and($kjkView?->block('academics.curriculum.lab_photo')?->image()?->focalX)->toBe(52.5);

    // 3. PMCTQuest (YAML blueprint + custom block + staged draft -> sync -> stamp -> publish -> DocumentView).
    $draft = app(StartDraftAction::class)(StartDraftInput::fromValidated([
        'documentable_type' => 'cohort',
        'documentable_id' => '2026',
        'blueprint_key' => 'pmctquest.tracks',
    ]), 'editor-2');

    app(SyncDocumentBlueprintAction::class)(
        $draft,
        SyncDocumentBlueprintInput::fromValidated([]),
        'editor-2',
    );

    $tracksSection = Section::query()->where('document_id', $draft->id)->where('key', 'tracks')->firstOrFail();
    app(StampRepeatableArticleAction::class)(
        $tracksSection,
        StampRepeatableArticleInput::fromValidated(['key' => 'quantum', 'heading' => 'Quantum Track']),
        'editor-2',
    );

    app(PromoteDraftAction::class)(PromoteDraftInput::fromValidated([
        'documentable_type' => 'cohort',
        'documentable_id' => '2026',
    ]), 'publisher-1');

    $questView = app(GetPublishedDocumentViewQuery::class)('cohort', '2026');
    expect($questView?->section('tracks')?->articles)->toHaveCount(3)
        ->and($questView?->block('tracks.quantum.level')?->payload)->toBe(['code' => 'CORE', 'tier' => 'intermediate'])
        ->and($questView?->block('overview.summary.apply')?->cta()?->url)->toBe('https://pmctquest.com/apply');
});
