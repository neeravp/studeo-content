<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Section;

/**
 * @extends Factory<Article>
 */
class ArticleFactory extends Factory
{
    protected $model = Article::class;

    public function definition(): array
    {
        return [
            'section_id' => Section::factory(),
            'key' => null,
            'position' => 0,
            'layout' => 'default',
            'variant' => null,
            'eyebrow' => null,
            'heading' => $this->faker->sentence(3),
            'subheading' => null,
            'icon' => null,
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
}
