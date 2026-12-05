<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Database\Eloquent\Builder;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\DuplicateKeyException;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\Section;
use Studeo\Content\Support\Tables;

final class ContentMutationGuard
{
    public function __construct(
        private readonly DocumentViewCache $cache,
    ) {}

    public function assertUniqueSectionKey(int $documentId, ?string $key, ?int $ignoreId = null): void
    {
        if ($key === null) {
            return;
        }

        $exists = Section::query()
            ->where('document_id', $documentId)
            ->where('key', $key)
            ->when($ignoreId !== null, static fn (Builder $query): Builder => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw DuplicateKeyException::forScope('section', $key);
        }
    }

    public function assertUniqueArticleKey(int $sectionId, ?string $key, ?int $ignoreId = null): void
    {
        if ($key === null) {
            return;
        }

        $exists = Article::query()
            ->where('section_id', $sectionId)
            ->where('key', $key)
            ->when($ignoreId !== null, static fn (Builder $query): Builder => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw DuplicateKeyException::forScope('article', $key);
        }
    }

    public function assertUniqueBlockKey(int $articleId, ?string $key, ?int $ignoreId = null): void
    {
        if ($key === null) {
            return;
        }

        $exists = Block::query()
            ->where('article_id', $articleId)
            ->where('key', $key)
            ->when($ignoreId !== null, static fn (Builder $query): Builder => $query->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw DuplicateKeyException::forScope('block', $key);
        }
    }

    public function documentIdForSection(int $sectionId): int
    {
        $documentId = Section::query()->whereKey($sectionId)->value('document_id');

        if (! is_numeric($documentId)) {
            throw ContentNotFoundException::section();
        }

        return (int) $documentId;
    }

    public function documentIdForArticle(int $articleId): int
    {
        $sectionsTable = Tables::name('sections');
        $articlesTable = Tables::name('articles');

        $documentId = Article::query()
            ->join($sectionsTable, "{$sectionsTable}.id", '=', "{$articlesTable}.section_id")
            ->where("{$articlesTable}.id", $articleId)
            ->value("{$sectionsTable}.document_id");

        if (! is_numeric($documentId)) {
            throw ContentNotFoundException::article();
        }

        return (int) $documentId;
    }

    public function documentIdForBlock(int $blockId): int
    {
        $sectionsTable = Tables::name('sections');
        $articlesTable = Tables::name('articles');
        $blocksTable = Tables::name('blocks');

        $documentId = Block::query()
            ->join($articlesTable, "{$articlesTable}.id", '=', "{$blocksTable}.article_id")
            ->join($sectionsTable, "{$sectionsTable}.id", '=', "{$articlesTable}.section_id")
            ->where("{$blocksTable}.id", $blockId)
            ->value("{$sectionsTable}.document_id");

        if (! is_numeric($documentId)) {
            throw ContentNotFoundException::block();
        }

        return (int) $documentId;
    }

    public function blockIdForListBlock(int $listBlockId): int
    {
        $blockId = ListBlock::query()->whereKey($listBlockId)->value('block_id');

        if (! is_numeric($blockId)) {
            throw ContentNotFoundException::block();
        }

        return (int) $blockId;
    }

    public function incrementDocumentVersion(int $documentId): void
    {
        Document::query()->whereKey($documentId)->increment('version');
        $this->cache->scheduleInvalidationForDocumentId($documentId);
    }
}
