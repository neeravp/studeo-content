<?php

declare(strict_types=1);

namespace Studeo\Content\Http;

use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;

final class HttpResourceLocator
{
    public function document(int $documentId): Document
    {
        $document = Document::query()->whereKey($documentId)->first();

        if ($document === null) {
            throw ContentNotFoundException::document();
        }

        return $document;
    }

    public function section(int $sectionId): Section
    {
        $section = Section::query()->whereKey($sectionId)->first();

        if ($section === null) {
            throw ContentNotFoundException::section();
        }

        return $section;
    }

    public function article(int $articleId): Article
    {
        $article = Article::query()->whereKey($articleId)->first();

        if ($article === null) {
            throw ContentNotFoundException::article();
        }

        return $article;
    }

    public function block(int $blockId): Block
    {
        $block = Block::query()->whereKey($blockId)->first();

        if ($block === null) {
            throw ContentNotFoundException::block();
        }

        return $block;
    }

    public function listBlockForBlock(int $blockId): ListBlock
    {
        $block = $this->block($blockId);
        $listBlock = ListBlock::query()->where('block_id', $block->id)->first();

        if ($listBlock === null) {
            throw ContentNotFoundException::block();
        }

        return $listBlock;
    }

    public function listItem(int $listItemId): ListItem
    {
        $item = ListItem::query()->whereKey($listItemId)->first();

        if ($item === null) {
            throw ContentNotFoundException::listItem();
        }

        return $item;
    }
}
