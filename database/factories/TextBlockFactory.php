<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\TextBlock;

/**
 * @extends Factory<TextBlock>
 */
class TextBlockFactory extends Factory
{
    protected $model = TextBlock::class;

    public function definition(): array
    {
        return [
            'block_id' => Block::factory()->ofType('text'),
            'title' => null,
            'content' => $this->faker->paragraphs(2, true),
            'format' => TextFormat::Plain,
        ];
    }

    public function markdown(): static
    {
        return $this->state([
            'format' => TextFormat::Markdown,
        ]);
    }

    public function html(): static
    {
        return $this->state([
            'format' => TextFormat::Html,
        ]);
    }
}
