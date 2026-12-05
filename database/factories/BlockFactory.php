<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Block;

/**
 * @extends Factory<Block>
 */
class BlockFactory extends Factory
{
    protected $model = Block::class;

    public function definition(): array
    {
        return [
            'article_id' => Article::factory(),
            'type' => 'text',
            'slot' => 'default',
            'key' => null,
            'position' => 0,
            'is_visible' => true,
        ];
    }

    public function hidden(): static
    {
        return $this->state([
            'is_visible' => false,
        ]);
    }

    public function keyed(string $key): static
    {
        return $this->state([
            'key' => $key,
        ]);
    }

    public function ofType(string $type): static
    {
        return $this->state([
            'type' => $type,
        ]);
    }

    public function inSlot(string $slot): static
    {
        return $this->state([
            'slot' => $slot,
        ]);
    }
}
