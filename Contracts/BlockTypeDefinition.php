<?php

declare(strict_types=1);

namespace Studeo\Content\Contracts;

use Illuminate\Database\Eloquent\Model;

interface BlockTypeDefinition
{
    public function type(): string;

    /**
     * @return class-string<Model>
     */
    public function modelClass(): string;

    /**
     * @return array<string, mixed>
     */
    public function defaultPayload(): array;

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function validatePayload(array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function persist(int $blockId, array $payload): Model;

    /**
     * @param  list<int>  $blockIds
     * @return array<int, Model>
     */
    public function hydrateBatch(array $blockIds): array;

    /**
     * @return array<string, mixed>
     */
    public function serialize(Model $typedBlock): array;

    public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model;
}
