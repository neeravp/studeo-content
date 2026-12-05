<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class ListBlockData extends OutputData
{
    /**
     * @param  list<ListItemData>  $items
     */
    public function __construct(
        public ?string $title,
        public ?string $intro,
        public ?string $outro,
        public string $variant,
        public array $items = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: DtoValues::nullableString($data, 'title'),
            intro: DtoValues::nullableString($data, 'intro'),
            outro: DtoValues::nullableString($data, 'outro'),
            variant: DtoValues::string($data, 'variant', 'bullet'),
            items: DtoValues::mapList($data, 'items', ListItemData::fromArray(...)),
        );
    }
}
