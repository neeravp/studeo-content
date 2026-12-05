<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Data\StampRepeatableArticleInput;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\Section;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;

final class RepeatableArticleStamper
{
    public function __construct(
        private readonly BlueprintRegistry $registry,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly OrderingService $ordering,
        private readonly BlueprintBlockMaterializer $materializer,
    ) {}

    /**
     * @return array{article: Article, documentId: int, blueprintKey: string, sectionKey: string, createdBlocks: int}
     */
    public function stamp(
        Section $section,
        StampRepeatableArticleInput $input,
        ?DocumentBlueprint $blueprint,
        ?ContentCapabilities $capabilities,
    ): array {
        $lockedSection = $this->lockSection($section->id);
        $document = $this->lockDocument($lockedSection->document_id);
        $resolved = $this->resolveBlueprint($document, $input, $blueprint);
        $sectionBp = $this->requireSectionBlueprint($resolved, $lockedSection);

        return $this->createFromTemplate($lockedSection, $document->id, $resolved, $sectionBp, $input, $capabilities);
    }

    /**
     * @return array{article: Article, documentId: int, blueprintKey: string, sectionKey: string, createdBlocks: int}
     */
    private function createFromTemplate(
        Section $section,
        int $documentId,
        DocumentBlueprint $blueprint,
        SectionBlueprint $sectionBlueprint,
        StampRepeatableArticleInput $input,
        ?ContentCapabilities $capabilities,
    ): array {
        $template = $this->requireRepeatableTemplate($sectionBlueprint);
        $this->materializer->assertArticleBlockTypesExist($template);
        $fields = $this->prepareArticleFields($template, $input);
        $policy = $capabilities ?? $sectionBlueprint->resolvedCapabilities($blueprint->getCapabilities());

        return $this->persistAndMaterialize($section, $documentId, $blueprint->key(), $template, $fields, $policy, $input->position);
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array{article: Article, documentId: int, blueprintKey: string, sectionKey: string, createdBlocks: int}
     */
    private function persistAndMaterialize(
        Section $section,
        int $documentId,
        string $blueprintKey,
        ArticleBlueprint $template,
        array $fields,
        ContentCapabilities $policy,
        ?int $position,
    ): array {
        $existingIds = $this->ordering->lockArticleIds($section->id);
        $this->assertCapabilitiesAndKey($policy, $section->id, count($existingIds), $fields);
        $article = Article::query()->create([...$fields, 'section_id' => $section->id, 'position' => count($existingIds)]);
        $this->ordering->placeArticle($section->id, $article->id, $existingIds, $position);
        $createdBlocks = $this->materializer->materializeArticleBlocks($article->id, $template);
        $this->guard->incrementDocumentVersion($documentId);

        return [
            'article' => $article->fresh() ?? $article,
            'documentId' => $documentId,
            'blueprintKey' => $blueprintKey,
            'sectionKey' => (string) $section->key,
            'createdBlocks' => $createdBlocks,
        ];
    }

    private function lockSection(int $sectionId): Section
    {
        $locked = Section::query()->whereKey($sectionId)->lockForUpdate()->first();

        if ($locked === null) {
            throw ContentNotFoundException::section();
        }

        return $locked;
    }

    private function lockDocument(int $documentId): Document
    {
        $locked = Document::query()->whereKey($documentId)->lockForUpdate()->first();

        if ($locked === null) {
            throw ContentNotFoundException::document();
        }

        return $locked;
    }

    private function resolveBlueprint(Document $document, StampRepeatableArticleInput $input, ?DocumentBlueprint $blueprint): DocumentBlueprint
    {
        if ($blueprint !== null) {
            return $blueprint;
        }

        $key = $input->blueprint_key ?? $document->blueprint_key;

        if ($this->isMissingKey($key)) {
            throw InvalidBlueprintException::invalidShape('Document has no blueprint_key for repeatable article stamping');
        }

        /** @var non-empty-string $key */
        return $this->registry->get($key);
    }

    private function requireSectionBlueprint(DocumentBlueprint $blueprint, Section $section): SectionBlueprint
    {
        $sectionBlueprint = $section->key === null ? null : $blueprint->findSection($section->key);

        if ($sectionBlueprint === null) {
            throw InvalidBlueprintException::invalidShape('Section is not declared in document blueprint');
        }

        return $sectionBlueprint;
    }

    private function requireRepeatableTemplate(SectionBlueprint $sectionBlueprint): ArticleBlueprint
    {
        $template = $sectionBlueprint->repeatableTemplate();

        if ($template === null) {
            throw CapabilityViolationException::disallowed('stamp_repeatable_article');
        }

        return $template;
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareArticleFields(ArticleBlueprint $template, StampRepeatableArticleInput $input): array
    {
        $fields = [
            'key' => $input->key,
            'position' => $input->position,
            'layout' => $template->getLayout(),
            'variant' => $input->variant ?? $template->getVariant(),
            'eyebrow' => $input->eyebrow ?? $template->getEyebrow(),
            'heading' => $input->heading ?? $template->getHeading(),
            'subheading' => $input->subheading ?? $template->getSubheading(),
            'icon' => $input->icon ?? $template->getIcon(),
            'is_visible' => $input->is_visible ?? $template->isVisible(),
        ];

        $this->validator->validateArticleFields($fields);

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function assertCapabilitiesAndKey(ContentCapabilities $policy, int $sectionId, int $currentCount, array $fields): void
    {
        $policy->assertCanAddArticles($currentCount);
        /** @var string $layout */
        $layout = $fields['layout'];
        /** @var ?string $variant */
        $variant = $fields['variant'];
        /** @var ?string $key */
        $key = $fields['key'];

        $policy->assertLayoutAllowed($layout);
        $policy->assertVariantAllowed($variant);
        $this->guard->assertUniqueArticleKey($sectionId, $key);
    }

    /**
     * @phpstan-assert-if-true null|'' $key
     */
    private function isMissingKey(?string $key): bool
    {
        return $key === null || $key === '';
    }
}
