<?php

declare(strict_types=1);

namespace Studeo\Content\Data;

use Studeo\Content\Support\DtoValues;
use Studeo\Content\Support\OutputData;

final readonly class EmbedBlockData extends OutputData
{
    /**
     * @param  array<string, mixed>  $params
     * @param  array<string, mixed>  $resolved
     */
    public function __construct(
        public string $provider,
        public ?string $reference = null,
        public array $params = [],
        public array $resolved = [],
    ) {}

    /**
     * @param  array<string, mixed>  $resolved
     */
    public function withResolved(array $resolved): self
    {
        return new self(
            provider: $this->provider,
            reference: $this->reference,
            params: $this->params,
            resolved: $resolved,
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            provider: DtoValues::string($data, 'provider'),
            reference: DtoValues::nullableString($data, 'reference'),
            params: DtoValues::assoc($data, 'params'),
            resolved: DtoValues::assoc($data, 'resolved'),
        );
    }
}
