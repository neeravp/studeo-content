<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class CtaBlockData extends OutputData
{
    public function __construct(
        public string $label,
        public string $url,
        public ?CtaTarget $target = null,
        public ?string $variant = null,
        public ?string $icon = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            label: DtoValues::string($data, 'label'),
            url: DtoValues::string($data, 'url', '/'),
            target: DtoValues::nullableEnum($data, 'target', CtaTarget::class),
            variant: DtoValues::nullableString($data, 'variant'),
            icon: DtoValues::nullableString($data, 'icon'),
        );
    }
}
