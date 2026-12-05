<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class SectionData extends OutputData
{
    /**
     * @param  list<ArticleData>  $articles
     */
    public function __construct(
        public int $id,
        public ?string $key,
        public int $position,
        public ?string $eyebrow,
        public ?string $heading,
        public ?string $subheading,
        public ?string $icon,
        public ?string $variant,
        public bool $isVisible,
        public array $articles = [],
    ) {}

    /**
     * @return list<ArticleData>
     */
    public function visibleArticles(): array
    {
        return array_values(array_filter(
            $this->articles,
            static fn (ArticleData $article): bool => $article->isVisible,
        ));
    }

    public function article(string $key): ?ArticleData
    {
        $matches = array_values(array_filter(
            $this->articles,
            static fn (ArticleData $article): bool => $article->key === $key,
        ));

        return $matches[0] ?? null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: DtoValues::int($data, 'id'),
            key: DtoValues::nullableString($data, 'key'),
            position: DtoValues::int($data, 'position'),
            eyebrow: DtoValues::nullableString($data, 'eyebrow'),
            heading: DtoValues::nullableString($data, 'heading'),
            subheading: DtoValues::nullableString($data, 'subheading'),
            icon: DtoValues::nullableString($data, 'icon'),
            variant: DtoValues::nullableString($data, 'variant'),
            isVisible: DtoValues::bool($data, 'is_visible', true),
            articles: DtoValues::mapList($data, 'articles', ArticleData::fromArray(...)),
        );
    }
}
