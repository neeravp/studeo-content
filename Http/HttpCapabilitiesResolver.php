<?php

declare(strict_types=1);

namespace Studeo\Content\Http;

use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\BlueprintRegistry;
use Studeo\Content\Support\ContentCapabilities;

final class HttpCapabilitiesResolver
{
    public function __construct(
        private readonly BlueprintRegistry $blueprints,
    ) {}

    public function forDocument(Document $document): ContentCapabilities
    {
        return $this->blueprints->capabilitiesFor($document->blueprint_key);
    }

    public function forSection(Section $section): ContentCapabilities
    {
        $document = Document::query()->whereKey($section->document_id)->first();

        return $this->blueprints->sectionCapabilitiesFor($document?->blueprint_key, $section->key);
    }

    public function forArticle(Article $article): ContentCapabilities
    {
        $section = Section::query()->whereKey($article->section_id)->first();

        if ($section === null) {
            return ContentCapabilities::freeform();
        }

        return $this->forSection($section);
    }

    public function forBlock(Block $block): ContentCapabilities
    {
        $article = Article::query()->whereKey($block->article_id)->first();

        if ($article === null) {
            return ContentCapabilities::freeform();
        }

        return $this->forArticle($article);
    }

    public function forListBlock(ListBlock $listBlock): ContentCapabilities
    {
        $block = Block::query()->whereKey($listBlock->block_id)->first();

        if ($block === null) {
            return ContentCapabilities::freeform();
        }

        return $this->forBlock($block);
    }

    public function forListItem(ListItem $item): ContentCapabilities
    {
        $listBlock = ListBlock::query()->whereKey($item->list_block_id)->first();

        if ($listBlock === null) {
            return ContentCapabilities::freeform();
        }

        return $this->forListBlock($listBlock);
    }
}
