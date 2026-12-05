<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class DocumentData extends OutputData
{
    /**
     * @param  list<SectionData>  $sections
     */
    public function __construct(
        public int $id,
        public string $documentableType,
        public string $documentableId,
        public DocumentState $state,
        public ?string $blueprintKey,
        public int $version,
        public ?string $publishedAt,
        public ContentCapabilitiesData $capabilities,
        public array $sections = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: DtoValues::int($data, 'id'),
            documentableType: DtoValues::string($data, 'documentable_type'),
            documentableId: DtoValues::string($data, 'documentable_id'),
            state: DtoValues::enum($data, 'state', DocumentState::class, DocumentState::Published),
            blueprintKey: DtoValues::nullableString($data, 'blueprint_key'),
            version: DtoValues::int($data, 'version', 1),
            publishedAt: DtoValues::nullableString($data, 'published_at'),
            capabilities: ContentCapabilitiesData::fromArray(DtoValues::assoc($data, 'capabilities')),
            sections: DtoValues::mapList($data, 'sections', SectionData::fromArray(...)),
        );
    }
}
