<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Studeo\Content\Models\ListBlock;
use Studeo\Content\Models\ListItem;

/**
 * @extends Factory<ListItem>
 */
class ListItemFactory extends Factory
{
    protected $model = ListItem::class;

    public function definition(): array
    {
        return [
            'list_block_id' => ListBlock::factory(),
            'parent_id' => null,
            'position' => 0,
            'label' => $this->faker->sentence(2),
            'body' => $this->faker->sentence(),
            'url' => null,
            'icon' => null,
        ];
    }

    public function childOf(ListItem $parent): static
    {
        return $this->state([
            'list_block_id' => $parent->list_block_id,
            'parent_id' => $parent->id,
        ]);
    }
}
