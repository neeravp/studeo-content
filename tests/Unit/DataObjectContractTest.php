<?php

declare(strict_types=1);

use Illuminate\Contracts\Support\Arrayable;
use Studeo\Content\Support\InputData;
use Studeo\Content\Support\OutputData;
use Studeo\Content\Support\PublicAction;

it('defines InputData and OutputData as abstract readonly Arrayable JsonSerializable bases', function (): void {
    foreach ([InputData::class, OutputData::class] as $baseClass) {
        $reflection = new ReflectionClass($baseClass);

        expect($reflection->isAbstract())->toBeTrue()
            ->and($reflection->isReadOnly())->toBeTrue()
            ->and($reflection->implementsInterface(Arrayable::class))->toBeTrue()
            ->and($reflection->implementsInterface(JsonSerializable::class))->toBeTrue();
    }
});

it('preserves public property names and recursively serializes nested Arrayable values on InputData', function (): void {
    $nested = new readonly class('hero') extends InputData
    {
        public function __construct(public string $sectionKey) {}
    };

    $input = new readonly class('About Page', [$nested], $nested) extends InputData
    {
        /**
         * @param  list<InputData>  $sectionItems
         */
        public function __construct(
            public string $documentTitle,
            public array $sectionItems,
            public InputData $primarySection,
            protected string $internalNote = 'hidden',
        ) {}
    };

    $expected = [
        'documentTitle' => 'About Page',
        'sectionItems' => [
            ['sectionKey' => 'hero'],
        ],
        'primarySection' => ['sectionKey' => 'hero'],
    ];

    expect($input->toArray())->toBe($expected)
        ->and(array_key_exists('internalNote', $input->toArray()))->toBeFalse()
        ->and(json_encode($input, JSON_THROW_ON_ERROR))->toBe(json_encode($expected, JSON_THROW_ON_ERROR));
});

it('converts public properties to snake_case and recursively serializes nested OutputData values', function (): void {
    $media = new readonly class('media-1', 'https://cdn.example.com/hero.webp') extends OutputData
    {
        public function __construct(
            public string $mediaRef,
            public string $publicUrl,
        ) {}
    };

    $block = new readonly class('block-1', 'col_1') extends OutputData
    {
        public function __construct(
            public string $blockId,
            public string $slotName,
        ) {}
    };

    $document = new readonly class('doc-1', 2, $media, [$block]) extends OutputData
    {
        /**
         * @param  list<OutputData>  $orderedBlocks
         */
        public function __construct(
            public string $documentId,
            public int $documentVersion,
            public OutputData $resolvedMedia,
            public array $orderedBlocks,
            protected string $hiddenSecret = 'do-not-expose',
        ) {}
    };

    $expected = [
        'document_id' => 'doc-1',
        'document_version' => 2,
        'resolved_media' => [
            'media_ref' => 'media-1',
            'public_url' => 'https://cdn.example.com/hero.webp',
        ],
        'ordered_blocks' => [
            [
                'block_id' => 'block-1',
                'slot_name' => 'col_1',
            ],
        ],
    ];

    expect($document->toArray())->toBe($expected)
        ->and(array_key_exists('hidden_secret', $document->toArray()))->toBeFalse()
        ->and(json_encode($document, JSON_THROW_ON_ERROR))->toBe(json_encode($expected, JSON_THROW_ON_ERROR));
});

it('defines PublicAction as a final readonly class-level attribute with an optional reason', function (): void {
    $reflection = new ReflectionClass(PublicAction::class);
    $attributes = $reflection->getAttributes(Attribute::class);

    expect($reflection->isFinal())->toBeTrue()
        ->and($reflection->isReadOnly())->toBeTrue()
        ->and($attributes)->toHaveCount(1)
        ->and($attributes[0]->newInstance()->flags)->toBe(Attribute::TARGET_CLASS);

    $default = new PublicAction;
    $explicit = new PublicAction('Runs reference-checked media cleanup');

    expect($default->reason)->toBe('')
        ->and($explicit->reason)->toBe('Runs reference-checked media cleanup');
});
