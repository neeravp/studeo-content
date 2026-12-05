<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class BlueprintSyncResultData extends OutputData
{
    /**
     * @param  list<string>  $orphanedSections
     * @param  list<string>  $orphanedArticles
     * @param  list<string>  $orphanedBlocks
     */
    public function __construct(
        public string $blueprintKey,
        public int $documentId,
        public int $createdSections,
        public int $createdArticles,
        public int $createdBlocks,
        public array $orphanedSections = [],
        public array $orphanedArticles = [],
        public array $orphanedBlocks = [],
        public bool $changed = false,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            blueprintKey: DtoValues::string($data, 'blueprint_key'),
            documentId: DtoValues::int($data, 'document_id'),
            createdSections: DtoValues::int($data, 'created_sections'),
            createdArticles: DtoValues::int($data, 'created_articles'),
            createdBlocks: DtoValues::int($data, 'created_blocks'),
            orphanedSections: DtoValues::nullableStringList($data, 'orphaned_sections') ?? [],
            orphanedArticles: DtoValues::nullableStringList($data, 'orphaned_articles') ?? [],
            orphanedBlocks: DtoValues::nullableStringList($data, 'orphaned_blocks') ?? [],
            changed: DtoValues::bool($data, 'changed'),
        );
    }
}
