<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class ListItemData extends OutputData
{
    /**
     * @param  list<self>  $children
     */
    public function __construct(
        public int $id,
        public ?int $parentId,
        public int $position,
        public ?string $label,
        public ?string $body,
        public ?string $url,
        public ?string $icon,
        public array $children = [],
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: DtoValues::int($data, 'id'),
            parentId: DtoValues::nullableInt($data, 'parent_id'),
            position: DtoValues::int($data, 'position'),
            label: DtoValues::nullableString($data, 'label'),
            body: DtoValues::nullableString($data, 'body'),
            url: DtoValues::nullableString($data, 'url'),
            icon: DtoValues::nullableString($data, 'icon'),
            children: DtoValues::mapList($data, 'children', self::fromArray(...)),
        );
    }
}
