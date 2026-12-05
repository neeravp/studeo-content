<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\ListBlock;

/**
 * @extends Factory<ListBlock>
 */
class ListBlockFactory extends Factory
{
    protected $model = ListBlock::class;

    public function definition(): array
    {
        return [
            'block_id' => Block::factory()->ofType('list'),
            'title' => null,
            'intro' => null,
            'outro' => null,
            'variant' => 'bullet',
        ];
    }
}
