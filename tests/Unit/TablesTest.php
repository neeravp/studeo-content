<?php

declare(strict_types=1);

use Studeo\Content\Support\Tables;

afterEach(function (): void {
    config()->set('content.table_prefix', 'content_');
    config()->set('content.tables', [
        'documents' => 'documents',
        'sections' => 'sections',
        'articles' => 'articles',
        'blocks' => 'blocks',
        'text_blocks' => 'text_blocks',
        'list_blocks' => 'list_blocks',
        'list_items' => 'list_items',
        'image_blocks' => 'image_blocks',
        'cta_blocks' => 'cta_blocks',
        'embed_blocks' => 'embed_blocks',
    ]);
});

it('resolves all default table names with the content prefix', function (): void {
    $expected = [
        'documents' => 'content_documents',
        'sections' => 'content_sections',
        'articles' => 'content_articles',
        'blocks' => 'content_blocks',
        'text_blocks' => 'content_text_blocks',
        'list_blocks' => 'content_list_blocks',
        'list_items' => 'content_list_items',
        'image_blocks' => 'content_image_blocks',
        'cta_blocks' => 'content_cta_blocks',
        'embed_blocks' => 'content_embed_blocks',
    ];

    expect(Tables::KEYS)->toBe(array_keys($expected));

    foreach ($expected as $key => $table) {
        expect(Tables::name($key))->toBe($table);
    }
});

it('applies custom prefixes and per-table suffix overrides with safe fallbacks', function (): void {
    config()->set('content.table_prefix', 'cms_');
    config()->set('content.tables.sections', 'bands');

    expect(Tables::name('sections'))->toBe('cms_bands')
        ->and(Tables::name('documents'))->toBe('cms_documents');

    config()->set('content.table_prefix', '');
    expect(Tables::name('sections'))->toBe('bands')
        ->and(Tables::name('blocks'))->toBe('blocks');

    config()->set('content.table_prefix', 123);
    config()->set('content.tables.sections', '');
    config()->set('content.tables.blocks', ['invalid']);

    expect(Tables::name('sections'))->toBe('content_sections')
        ->and(Tables::name('blocks'))->toBe('content_blocks');
});

it('refuses unknown table keys', function (): void {
    expect(fn () => Tables::name('unknown_table'))
        ->toThrow(InvalidArgumentException::class, 'documents, sections');
});

it('builds deterministic bounded index names across index types and truncates with a hash', function (): void {
    expect(Tables::MAX_INDEX_NAME_LENGTH)->toBe(63);

    expect(Tables::indexName('sections', ['document-id'], 'foreign'))
        ->toBe('content_sections_document_id_foreign')
        ->and(Tables::indexName('list_items', ['list_block.id'], 'check'))
        ->toBe('content_list_items_list_block_id_check')
        ->and(Tables::indexName('sections', ['document_id', 'key'], 'unique'))
        ->toBe('content_sections_document_id_key_unique');

    $documentsUnique = Tables::indexName('documents', ['documentable_type', 'documentable_id', 'state'], 'unique');

    expect($documentsUnique)->toBe(Tables::indexName('documents', ['documentable_type', 'documentable_id', 'state'], 'unique'))
        ->and(strlen($documentsUnique))->toBe(63)
        ->and($documentsUnique)->toMatch('/\Acontent_documents_documentable_type_documentable_id_st_[a-f0-9]{8}\z/');

    config()->set('content.table_prefix', 'studeo_custom_long_prefix_2026_');

    $first = Tables::indexName('embed_blocks', ['very_long_alpha_column_name_one'], 'index');
    $second = Tables::indexName('embed_blocks', ['very_long_alpha_column_name_two'], 'index');

    expect($first)->toBe(Tables::indexName('embed_blocks', ['very_long_alpha_column_name_one'], 'index'))
        ->and(strlen($first))->toBe(63)
        ->and(strlen($second))->toBe(63)
        ->and(substr($first, 0, 54))->toBe(substr($second, 0, 54))
        ->and($first)->not->toBe($second)
        ->and($first)->toMatch('/\A[a-z0-9_]{54}_[a-f0-9]{8}\z/');
});

it('refuses empty column lists or unsupported index types', function (): void {
    expect(fn () => Tables::indexName('documents', [], 'index'))
        ->toThrow(InvalidArgumentException::class, 'column')
        ->and(fn () => Tables::indexName('documents', ['state'], 'primary'))
        ->toThrow(InvalidArgumentException::class, 'index type');
});
