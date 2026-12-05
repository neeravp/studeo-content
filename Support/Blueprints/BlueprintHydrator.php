<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

use Studeo\Content\Exceptions\InvalidBlueprintException;

final class BlueprintHydrator
{
    /**
     * @param  array<string, mixed>  $definition
     */
    public static function hydrateSection(SectionBlueprint $section, array $definition): void
    {
        $section
            ->variant(BlueprintSchema::optionalString($definition, 'variant', 'Section'))
            ->eyebrow(BlueprintSchema::optionalString($definition, 'eyebrow', 'Section'))
            ->heading(BlueprintSchema::optionalString($definition, 'heading', 'Section'))
            ->subheading(BlueprintSchema::optionalString($definition, 'subheading', 'Section'))
            ->icon(BlueprintSchema::optionalString($definition, 'icon', 'Section'))
            ->visible(BlueprintSchema::optionalBool($definition, 'is_visible', true, 'Section'))
            ->editableFields(BlueprintFieldSchema::optionalFieldList($definition, 'Section'));

        self::applySectionCapabilities($section, $definition);
        self::applySectionArticles($section, $definition);
        self::applyRepeatableArticle($section, $definition);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public static function hydrateArticle(ArticleBlueprint $article, array $definition): void
    {
        $article
            ->layout(BlueprintSchema::optionalString($definition, 'layout', 'Article') ?? 'default')
            ->variant(BlueprintSchema::optionalString($definition, 'variant', 'Article'))
            ->eyebrow(BlueprintSchema::optionalString($definition, 'eyebrow', 'Article'))
            ->heading(BlueprintSchema::optionalString($definition, 'heading', 'Article'))
            ->subheading(BlueprintSchema::optionalString($definition, 'subheading', 'Article'))
            ->icon(BlueprintSchema::optionalString($definition, 'icon', 'Article'))
            ->visible(BlueprintSchema::optionalBool($definition, 'is_visible', true, 'Article'))
            ->editableFields(BlueprintFieldSchema::optionalFieldList($definition, 'Article'));

        self::applyArticleBlocks($article, $definition);
        self::applyArticleSlots($article, $definition);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function applySectionCapabilities(SectionBlueprint $section, array $definition): void
    {
        if (self::isMissingOrNull($definition, 'capabilities')) {
            return;
        }

        $capabilities = BlueprintSchema::optionalAssoc($definition, 'capabilities', 'Section');
        $section->capabilities(BlueprintCapabilitiesCodec::fromArray($capabilities));
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function applySectionArticles(SectionBlueprint $section, array $definition): void
    {
        $articles = BlueprintSchema::optionalAssocList($definition, 'articles', 'Section');

        foreach ($articles as $articleData) {
            $key = BlueprintSchema::requireString($articleData, 'key', 'Article');
            $section->article($key, static fn (ArticleBlueprint $article) => self::hydrateArticle($article, $articleData));
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function applyRepeatableArticle(SectionBlueprint $section, array $definition): void
    {
        if (self::isMissingOrNull($definition, 'repeatable_article')) {
            return;
        }

        $repeatable = BlueprintSchema::optionalAssoc($definition, 'repeatable_article', 'Section');
        $min = BlueprintSchema::optionalInt($repeatable, 'min', 0, 'Repeatable article');
        $max = BlueprintSchema::optionalNullableInt($repeatable, 'max', 'Repeatable article');
        $template = self::resolveRepeatableTemplate($repeatable);

        $section->repeatableArticle(
            static fn (ArticleBlueprint $article) => self::hydrateArticle($article, $template),
            $min,
            $max,
        );
    }

    /**
     * @param  array<string, mixed>  $repeatable
     * @return array<string, mixed>
     */
    private static function resolveRepeatableTemplate(array $repeatable): array
    {
        if (! array_key_exists('template', $repeatable)) {
            return $repeatable;
        }

        if (! is_array($repeatable['template'])) {
            throw InvalidBlueprintException::invalidShape('Repeatable article [template] must be an array');
        }

        /** @var array<string, mixed> $template */
        $template = $repeatable['template'];

        return $template;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function applyArticleBlocks(ArticleBlueprint $article, array $definition): void
    {
        $blocks = BlueprintSchema::optionalAssocList($definition, 'blocks', 'Article');

        foreach ($blocks as $blockData) {
            self::addBlock($article, $blockData);
        }
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function applyArticleSlots(ArticleBlueprint $article, array $definition): void
    {
        $slots = BlueprintSchema::optionalAssoc($definition, 'slots', 'Article');

        foreach ($slots as $slotName => $slotBlocks) {
            self::hydrateSlotBlocks($article, (string) $slotName, $slotBlocks);
        }
    }

    private static function hydrateSlotBlocks(ArticleBlueprint $article, string $slotName, mixed $slotBlocks): void
    {
        if (! self::isBlockList($slotBlocks)) {
            throw InvalidBlueprintException::invalidShape("Article slot [{$slotName}] must be a list of blocks");
        }

        /** @var list<mixed> $slotBlocks */
        $article->slot($slotName, static function (ArticleBlueprint $slotArticle) use ($slotBlocks, $slotName): void {
            self::addSlotBlockList($slotArticle, $slotBlocks, $slotName);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function isMissingOrNull(array $data, string $key): bool
    {
        return ! array_key_exists($key, $data) || $data[$key] === null;
    }

    private static function isBlockList(mixed $value): bool
    {
        return is_array($value) && array_is_list($value);
    }

    /**
     * @param  list<mixed>  $slotBlocks
     */
    private static function addSlotBlockList(ArticleBlueprint $article, array $slotBlocks, string $slotName): void
    {
        foreach ($slotBlocks as $blockData) {
            if (! is_array($blockData)) {
                throw InvalidBlueprintException::invalidShape("Each block in slot [{$slotName}] must be an array");
            }

            /** @var array<string, mixed> $blockData */
            self::addBlock($article, $blockData, $slotName);
        }
    }

    /**
     * @param  array<string, mixed>  $blockData
     */
    private static function addBlock(ArticleBlueprint $article, array $blockData, ?string $defaultSlot = null): void
    {
        $type = BlueprintSchema::requireString($blockData, 'type', 'Block');
        $key = BlueprintSchema::requireString($blockData, 'key', 'Block');
        $slot = BlueprintSchema::optionalString($blockData, 'slot', 'Block') ?? $defaultSlot;
        $defaults = BlueprintSchema::optionalAssoc($blockData, 'defaults', 'Block');
        $isVisible = BlueprintSchema::optionalBool($blockData, 'is_visible', true, 'Block');
        $editableFields = BlueprintFieldSchema::optionalFieldList($blockData, 'Block', $type);

        $article->block($type, $key, $defaults, $slot, $isVisible, $editableFields);
    }
}
