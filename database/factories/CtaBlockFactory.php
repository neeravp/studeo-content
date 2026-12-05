<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\CtaBlock;

/**
 * @extends Factory<CtaBlock>
 */
class CtaBlockFactory extends Factory
{
    protected $model = CtaBlock::class;

    public function definition(): array
    {
        return [
            'block_id' => Block::factory()->ofType('cta'),
            'label' => $this->faker->sentence(2),
            'url' => 'https://example.test/'.Str::lower(Str::random(6)),
            'target' => CtaTarget::Self,
            'variant' => null,
            'icon' => null,
        ];
    }

    public function blankTarget(): static
    {
        return $this->state([
            'target' => CtaTarget::Blank,
        ]);
    }
}
