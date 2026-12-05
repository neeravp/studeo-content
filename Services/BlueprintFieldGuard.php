<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;

final class BlueprintFieldGuard
{
    public function __construct(
        private readonly BlueprintFieldPolicyResolver $policy,
    ) {}

    /**
     * @param  array<string, mixed>  $provided
     */
    public function assertSectionFieldsAllowed(Section $locked, array $provided): void
    {
        $allowed = $this->policy->sectionEditableFields($this->documentBlueprintKey($locked->document_id), $locked->key);
        $this->assertChangedAllowed($allowed, $provided, ['key', 'is_visible', 'position'], static fn (string $f): mixed => $locked->getAttribute($f));
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    public function assertArticleFieldsAllowed(Article $locked, array $provided): void
    {
        $section = Section::query()->whereKey($locked->section_id)->first(['document_id', 'key']);
        $blueprintKey = $section === null ? null : $this->documentBlueprintKey($section->document_id);
        $allowed = $this->policy->articleEditableFields($blueprintKey, $section?->key, $locked->key);
        $this->assertChangedAllowed($allowed, $provided, ['key', 'is_visible', 'position'], static fn (string $f): mixed => $locked->getAttribute($f));
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $validated
     */
    public function assertBlockPayloadFieldsAllowed(Block $locked, array $before, array $validated): void
    {
        $ctx = $this->articleContext($locked->article_id);
        $allowed = $this->policy->blockEditableFields($ctx['blueprintKey'], $ctx['sectionKey'], $ctx['articleKey'], $locked->key);
        $this->assertChangedAllowed($allowed, $validated, [], static fn (string $f): mixed => $before[$f] ?? null);
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    public function assertNewListItemFieldsAllowed(int $listBlockId, array $provided): void
    {
        $allowed = $this->listItemAllowedFields($listBlockId);

        if ($allowed === null) {
            return;
        }

        foreach ($provided as $field => $value) {
            $this->assertNewItemEntry($field, $value, $allowed);
        }
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    public function assertListItemFieldsAllowed(ListItem $locked, array $provided): void
    {
        $allowed = $this->listItemAllowedFields($locked->list_block_id);
        $this->assertChangedAllowed($allowed, $provided, ['parent_id', 'position'], static fn (string $f): mixed => $locked->getAttribute($f));
    }

    /**
     * @return list<string>|null
     */
    private function listItemAllowedFields(int $listBlockId): ?array
    {
        $blockId = ListBlock::query()->whereKey($listBlockId)->value('block_id');
        $block = is_numeric($blockId) ? Block::query()->whereKey((int) $blockId)->first() : null;

        if ($block === null) {
            return null;
        }

        $ctx = $this->articleContext($block->article_id);

        return $this->policy->listItemEditableFields($ctx['blueprintKey'], $ctx['sectionKey'], $ctx['articleKey'], $block->key);
    }

    /**
     * @param  list<string>|null  $allowed
     * @param  array<string, mixed>  $provided
     * @param  list<string>  $ignoredFields
     * @param  callable(string): mixed  $currentValue
     */
    private function assertChangedAllowed(?array $allowed, array $provided, array $ignoredFields, callable $currentValue): void
    {
        if ($allowed === null) {
            return;
        }

        foreach ($provided as $field => $value) {
            $this->assertEntryAllowed($field, $value, $currentValue($field), $allowed, $ignoredFields);
        }
    }

    /**
     * @param  list<string>  $allowed
     * @param  list<string>  $ignoredFields
     */
    private function assertEntryAllowed(string $field, mixed $value, mixed $current, array $allowed, array $ignoredFields): void
    {
        if (in_array($field, $ignoredFields, true)) {
            return;
        }

        if ($this->isDisallowedChange($field, $value, $current, $allowed)) {
            throw CapabilityViolationException::disallowedField($field);
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function assertNewItemEntry(string $field, mixed $value, array $allowed): void
    {
        if ($this->isIgnoredNewItemField($field, $value)) {
            return;
        }

        if (! in_array($field, $allowed, true)) {
            throw CapabilityViolationException::disallowedField("items.{$field}");
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function isDisallowedChange(string $field, mixed $incoming, mixed $current, array $allowed): bool
    {
        return ! in_array($field, $allowed, true) && $this->valuesDiffer($incoming, $current);
    }

    private function isIgnoredNewItemField(string $field, mixed $value): bool
    {
        return in_array($field, ['parent_id', 'position'], true) || $value === null;
    }

    private function valuesDiffer(mixed $incoming, mixed $current): bool
    {
        if ($this->bothNumeric($incoming, $current)) {
            return (float) $incoming !== (float) $current;
        }

        return $incoming !== $current;
    }

    private function bothNumeric(mixed $a, mixed $b): bool
    {
        return (is_int($a) || is_float($a)) && (is_int($b) || is_float($b));
    }

    /**
     * @return array{blueprintKey: string|null, sectionKey: string|null, articleKey: string|null}
     */
    private function articleContext(int $articleId): array
    {
        $article = Article::query()->whereKey($articleId)->first(['section_id', 'key']);

        if ($article === null) {
            return ['blueprintKey' => null, 'sectionKey' => null, 'articleKey' => null];
        }

        $section = Section::query()->whereKey($article->section_id)->first(['document_id', 'key']);
        $blueprintKey = $section === null ? null : $this->documentBlueprintKey($section->document_id);

        return ['blueprintKey' => $blueprintKey, 'sectionKey' => $section?->key, 'articleKey' => $article->key];
    }

    private function documentBlueprintKey(int $documentId): ?string
    {
        $key = Document::query()->whereKey($documentId)->value('blueprint_key');

        return $this->isNonEmptyString($key) ? $key : null;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $value
     */
    private function isNonEmptyString(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
