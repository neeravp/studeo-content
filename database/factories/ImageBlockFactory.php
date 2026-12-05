<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\ImageBlock;

/**
 * @extends Factory<ImageBlock>
 */
class ImageBlockFactory extends Factory
{
    protected $model = ImageBlock::class;

    public function definition(): array
    {
        return [
            'block_id' => Block::factory()->ofType('image'),
            'media_ref' => 'images/'.Str::ulid(),
            'media_preset' => 'image',
            'title' => null,
            'alt_text' => $this->faker->sentence(4),
            'caption' => null,
            'link_url' => null,
            'focal_x' => null,
            'focal_y' => null,
            'frame' => null,
            'lightbox' => false,
        ];
    }

    public function emptySlot(): static
    {
        return $this->state([
            'media_ref' => null,
            'focal_x' => null,
            'focal_y' => null,
        ]);
    }

    public function withFocalPoint(float $x, float $y): static
    {
        return $this->state([
            'focal_x' => $x,
            'focal_y' => $y,
        ]);
    }

    public function lightbox(): static
    {
        return $this->state([
            'lightbox' => true,
        ]);
    }
}
