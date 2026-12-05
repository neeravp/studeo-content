<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Support\Blueprints\ArticleBlueprint;
use Studeo\Content\Support\Blueprints\BlockBlueprint;
use Studeo\Content\Support\Blueprints\BlueprintFieldSchema;
use Studeo\Content\Support\Blueprints\SectionBlueprint;

final class BlueprintFieldPolicyResolver
{
    public function __construct(
        private readonly BlueprintRegistry $blueprints,
        private readonly BlueprintFieldOverrideLookup $overrides,
    ) {}

    /**
     * @return list<string>|null
     */
    public function sectionEditableFields(?string $blueprintKey, ?string $sectionKey): ?array
    {
        $override = $this->overrides->forSection($blueprintKey, $sectionKey);

        if ($override !== null) {
            return $override['fields'];
        }

        $blueprint = $this->findBlueprint($blueprintKey);

        if ($blueprint === null) {
            return null;
        }

        return $this->resolveSectionFields($blueprint, $this->findSection($blueprint, $sectionKey));
    }

    /**
     * @return list<string>|null
     */
    public function articleEditableFields(?string $blueprintKey, ?string $sectionKey, ?string $articleKey): ?array
    {
        $override = $this->overrides->forArticle($blueprintKey, $sectionKey, $articleKey);

        if ($override !== null) {
            return $override['fields'];
        }

        $blueprint = $this->findBlueprint($blueprintKey);

        if ($blueprint === null) {
            return null;
        }

        return $this->resolveArticleFields($blueprint, $this->findArticle($this->findSection($blueprint, $sectionKey), $articleKey));
    }

    /**
     * @return list<string>|null
     */
    public function blockEditableFields(?string $blueprintKey, ?string $sectionKey, ?string $articleKey, ?string $blockKey): ?array
    {
        $blueprint = $this->findBlueprint($blueprintKey);
        $article = $this->findArticle($this->findSection($blueprint, $sectionKey), $articleKey);
        $block = $this->findBlock($article, $blockKey);
        $override = $this->overrides->forBlock($blueprintKey, $sectionKey, $articleKey, $blockKey, $block?->type);

        if ($override !== null) {
            return $override['fields'];
        }

        return $blueprint === null ? null : $this->resolveBlockFields($blueprint, $block);
    }

    /**
     * @return list<string>|null
     */
    public function listItemEditableFields(?string $blueprintKey, ?string $sectionKey, ?string $articleKey, ?string $blockKey): ?array
    {
        $fields = $this->blockEditableFields($blueprintKey, $sectionKey, $articleKey, $blockKey);

        if ($fields === null) {
            return null;
        }

        return $this->extractListItemFields($fields);
    }

    /**
     * @param  list<string>  $fields
     * @return list<string>
     */
    private function extractListItemFields(array $fields): array
    {
        $prefixed = array_filter($fields, static fn (string $field): bool => str_starts_with($field, 'items.'));

        return array_values(array_map(static fn (string $field): string => substr($field, strlen('items.')), $prefixed));
    }

    /**
     * @return list<string>|null
     */
    private function resolveSectionFields(DocumentBlueprint $blueprint, ?SectionBlueprint $section): ?array
    {
        if ($section === null) {
            return null;
        }

        if ($section->getEditableFields() !== null) {
            return $section->getEditableFields();
        }

        return $blueprint->restrictsFieldsToDeclared()
            ? BlueprintFieldSchema::declaredStructuralFields(
                $section->getEyebrow(),
                $section->getHeading(),
                $section->getSubheading(),
                $section->getIcon(),
            )
            : null;
    }

    /**
     * @return list<string>|null
     */
    private function resolveArticleFields(DocumentBlueprint $blueprint, ?ArticleBlueprint $article): ?array
    {
        if ($article === null) {
            return null;
        }

        if ($article->getEditableFields() !== null) {
            return $article->getEditableFields();
        }

        return $blueprint->restrictsFieldsToDeclared()
            ? BlueprintFieldSchema::declaredStructuralFields(
                $article->getEyebrow(),
                $article->getHeading(),
                $article->getSubheading(),
                $article->getIcon(),
            )
            : null;
    }

    /**
     * @return list<string>|null
     */
    private function resolveBlockFields(DocumentBlueprint $blueprint, ?BlockBlueprint $block): ?array
    {
        if ($block === null) {
            return null;
        }

        if ($block->editableFields !== null) {
            return $block->editableFields;
        }

        return $blueprint->restrictsFieldsToDeclared()
            ? BlueprintFieldSchema::declaredBlockFields($block->type, $block->defaults)
            : null;
    }

    private function findBlueprint(?string $blueprintKey): ?DocumentBlueprint
    {
        if (! $this->hasRegisteredBlueprint($blueprintKey)) {
            return null;
        }

        /** @var non-empty-string $blueprintKey */
        return $this->blueprints->get($blueprintKey);
    }

    private function findSection(?DocumentBlueprint $blueprint, ?string $sectionKey): ?SectionBlueprint
    {
        if ($blueprint === null) {
            return null;
        }

        return $this->isFilled($sectionKey) ? $blueprint->findSection($sectionKey) : null;
    }

    private function findArticle(?SectionBlueprint $section, ?string $articleKey): ?ArticleBlueprint
    {
        if ($section === null) {
            return null;
        }

        return $this->findKeyedArticle($section, $articleKey) ?? $section->repeatableTemplate();
    }

    private function findKeyedArticle(SectionBlueprint $section, ?string $articleKey): ?ArticleBlueprint
    {
        if (! $this->isFilled($articleKey)) {
            return null;
        }

        /** @var non-empty-string $articleKey */
        return $section->findArticle($articleKey);
    }

    private function findBlock(?ArticleBlueprint $article, ?string $blockKey): ?BlockBlueprint
    {
        if ($article === null) {
            return null;
        }

        return $this->isFilled($blockKey) ? $article->findBlock($blockKey) : null;
    }

    private function hasRegisteredBlueprint(?string $blueprintKey): bool
    {
        return $this->isFilled($blueprintKey) && $this->blueprints->has((string) $blueprintKey);
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private function isFilled(?string $value): bool
    {
        return $value !== null && $value !== '';
    }
}
