<?php

declare(strict_types=1);

return [
    'table_prefix' => 'content_',

    'tables' => [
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
    ],

    'cache' => [
        'enabled' => true,
        'store' => null,
        'prefix' => 'studeo_content:',
        'ttl' => 3600,
    ],

    'media' => [
        'default_preset' => 'image',
        'uploads_enabled' => true,
    ],

    'lists' => [
        'max_depth' => 5,
    ],

    'embeds' => [
        'enabled' => false,
    ],

    'blueprints' => [
        'editable_fields' => [],
    ],

    'routes' => [
        'enabled' => false,
        'prefix' => 'api/content',
        'middleware' => ['api'],
    ],
];
