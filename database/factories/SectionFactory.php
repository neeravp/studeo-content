<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Studeo\Content\Models\Document;
use Studeo\Content\Models\Section;

/**
 * @extends Factory<Section>
 */
class SectionFactory extends Factory
{
    protected $model = Section::class;

    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'key' => null,
            'position' => 0,
            'eyebrow' => null,
            'heading' => $this->faker->sentence(3),
            'subheading' => null,
            'icon' => null,
            'variant' => null,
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
