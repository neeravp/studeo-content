<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class TextBlockData extends OutputData
{
    public function __construct(
        public ?string $title,
        public string $content,
        public TextFormat $format,
        public string $renderedHtml,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: DtoValues::nullableString($data, 'title'),
            content: DtoValues::string($data, 'content'),
            format: DtoValues::enum($data, 'format', TextFormat::class, TextFormat::Plain),
            renderedHtml: DtoValues::string($data, 'rendered_html'),
        );
    }
}
