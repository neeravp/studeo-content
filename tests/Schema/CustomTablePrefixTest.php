<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\ImageBlock;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;
use Studeo\Content\Models\Section;
use Studeo\Content\Models\TextBlock;
use Studeo\Content\Support\Tables;

it('supports long custom table prefixes, per-table overrides, bounded index names, and clean rollback', function (): void {
    $originalPrefix = config('content.table_prefix');
    $originalTables = config('content.tables');
    $defaultExistedBefore = Schema::hasTable('content_documents');

    $customPrefix = 'acme_cms_custom_content_prefix_';
    $migrationFiles = glob(__DIR__.'/../../database/migrations/*.php') ?: [];
    sort($migrationFiles, SORT_STRING);

    expect($migrationFiles)->toHaveCount(10);

    $migrations = array_map(
        static function (string $path): Migration {
            /** @var Migration $migration */
            $migration = require $path;

            return $migration;
        },
        $migrationFiles,
    );

    config()->set('content.table_prefix', $customPrefix);
    config()->set('content.tables.documents', 'docs');

    try {
        foreach ($migrations as $migration) {
            if (! method_exists($migration, 'up')) {
                throw new RuntimeException('Migration must define up().');
            }

            $migration->up();
        }

        expect(Tables::name('documents'))->toBe('acme_cms_custom_content_prefix_docs')
            ->and(strlen(Tables::indexName('documents', ['documentable_type', 'documentable_id', 'state'], 'unique')))
            ->toBe(Tables::MAX_INDEX_NAME_LENGTH);

        foreach (Tables::KEYS as $key) {
            expect(Schema::hasTable(Tables::name($key)))->toBeTrue("Missing custom table [{$key}]");
        }

        $document = Document::factory()->create();
        $section = Section::factory()->for($document)->keyed('hero')->create();
        $article = Article::factory()->for($section)->keyed('intro')->create();
        $block = Block::factory()->for($article)->ofType('text')->keyed('body')->create();
        $text = TextBlock::factory()->for($block)->create();
        $listPlacement = Block::factory()->for($article)->ofType('list')->create(['position' => 1]);
        $list = ListBlock::factory()->for($listPlacement)->create();
        $item = ListItem::factory()->for($list)->create();
        $imagePlacement = Block::factory()->for($article)->ofType('image')->create(['position' => 2]);
        $image = ImageBlock::factory()->for($imagePlacement)->withFocalPoint(40.0, 60.0)->create();

        expect($document->getTable())->toBe('acme_cms_custom_content_prefix_docs')
            ->and($section->getTable())->toBe('acme_cms_custom_content_prefix_sections')
            ->and($text->getTable())->toBe('acme_cms_custom_content_prefix_text_blocks')
            ->and($image->focal_x)->toBe(40.0);

        expect(fn () => Section::factory()->for($document)->keyed('hero')->create(['position' => 1]))
            ->toThrow(QueryException::class);

        $document->delete();

        contentDatabaseMissing(Tables::name('sections'), ['id' => $section->id]);
        contentDatabaseMissing(Tables::name('list_items'), ['id' => $item->id]);
        contentDatabaseMissing(Tables::name('image_blocks'), ['id' => $image->id]);
    } finally {
        foreach (array_reverse($migrations) as $migration) {
            if (method_exists($migration, 'down')) {
                $migration->down();
            }
        }

        $remainingTables = array_filter(
            Tables::KEYS,
            static fn (string $key): bool => Schema::hasTable(Tables::name($key)),
        );

        config()->set('content.table_prefix', $originalPrefix);
        config()->set('content.tables', $originalTables);

        expect($remainingTables)->toBe([])
            ->and(Schema::hasTable('content_documents'))->toBe($defaultExistedBefore);
    }
});
