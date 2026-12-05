<?php

declare(strict_types=1);

namespace Studeo\Content\Services\BlockTypes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;
use InvalidArgumentException;
use Studeo\Content\Contracts\BlockTypeDefinition;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Models\TextBlock;

final class TextBlockDefinition implements BlockTypeDefinition
{
    public function type(): string
    {
        return 'text';
    }

    public function modelClass(): string
    {
        return TextBlock::class;
    }

    public function defaultPayload(): array
    {
        return [
            'title' => null,
            'content' => '',
            'format' => TextFormat::Plain->value,
        ];
    }

    public function validatePayload(array $payload): array
    {
        /** @var array<string, mixed> $validated */
        $validated = Validator::make($payload, [
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['present', 'string'],
            'format' => ['sometimes', 'string', new Enum(TextFormat::class)],
        ])->validate();

        return array_merge($this->defaultPayload(), $validated);
    }

    public function persist(int $blockId, array $payload): Model
    {
        $merged = array_merge($this->defaultPayload(), $payload);

        return TextBlock::query()->updateOrCreate(
            ['block_id' => $blockId],
            [
                'title' => $merged['title'],
                'content' => $merged['content'],
                'format' => $merged['format'],
            ],
        );
    }

    public function hydrateBatch(array $blockIds): array
    {
        if ($blockIds === []) {
            return [];
        }

        /** @var array<int, TextBlock> $models */
        $models = TextBlock::query()
            ->whereIn('block_id', $blockIds)
            ->get()
            ->keyBy('block_id')
            ->all();

        return $models;
    }

    public function serialize(Model $typedBlock): array
    {
        $textBlock = $this->requireTextBlock($typedBlock);

        return [
            'title' => $textBlock->title,
            'content' => $textBlock->content,
            'format' => $textBlock->format->value,
        ];
    }

    public function cloneToBlock(Model $sourceTypedBlock, int $targetBlockId): Model
    {
        return $this->persist($targetBlockId, $this->serialize($sourceTypedBlock));
    }

    private function requireTextBlock(Model $typedBlock): TextBlock
    {
        if (! $typedBlock instanceof TextBlock) {
            throw new InvalidArgumentException('Expected instance of '.TextBlock::class.'.');
        }

        return $typedBlock;
    }
}
