<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class BlockData extends OutputData
{
    /**
     * @param  OutputData|array<string, mixed>|null  $payload
     */
    public function __construct(
        public int $id,
        public string $type,
        public string $slot,
        public ?string $key,
        public int $position,
        public bool $isVisible,
        public OutputData|array|null $payload = null,
    ) {}

    public function text(): ?TextBlockData
    {
        return $this->payload instanceof TextBlockData ? $this->payload : null;
    }

    public function list(): ?ListBlockData
    {
        return $this->payload instanceof ListBlockData ? $this->payload : null;
    }

    public function image(): ?ImageBlockData
    {
        return $this->payload instanceof ImageBlockData ? $this->payload : null;
    }

    public function cta(): ?CtaBlockData
    {
        return $this->payload instanceof CtaBlockData ? $this->payload : null;
    }

    public function embed(): ?EmbedBlockData
    {
        return $this->payload instanceof EmbedBlockData ? $this->payload : null;
    }

    /**
     * @param  OutputData|array<string, mixed>|null  $payload
     */
    public function withPayload(OutputData|array|null $payload): self
    {
        return new self(
            id: $this->id,
            type: $this->type,
            slot: $this->slot,
            key: $this->key,
            position: $this->position,
            isVisible: $this->isVisible,
            payload: $payload,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $type = DtoValues::string($data, 'type');

        return new self(
            id: DtoValues::int($data, 'id'),
            type: $type,
            slot: DtoValues::string($data, 'slot', 'default'),
            key: DtoValues::nullableString($data, 'key'),
            position: DtoValues::int($data, 'position'),
            isVisible: DtoValues::bool($data, 'is_visible', true),
            payload: self::hydratePayload($type, $data['payload'] ?? null),
        );
    }

    /**
     * @return OutputData|array<string, mixed>|null
     */
    private static function hydratePayload(string $type, mixed $raw): OutputData|array|null
    {
        if ($raw instanceof OutputData) {
            return $raw;
        }

        if (! is_array($raw)) {
            return null;
        }

        /** @var array<string, mixed> $raw */
        return match ($type) {
            'text' => TextBlockData::fromArray($raw),
            'list' => ListBlockData::fromArray($raw),
            'image' => ImageBlockData::fromArray($raw),
            'cta' => CtaBlockData::fromArray($raw),
            'embed' => EmbedBlockData::fromArray($raw),
            default => $raw,
        };
    }
}
