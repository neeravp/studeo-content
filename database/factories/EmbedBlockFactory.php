<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Content\Models\Block;
use Studeo\Content\Models\EmbedBlock;

/**
 * @extends Factory<EmbedBlock>
 */
class EmbedBlockFactory extends Factory
{
    protected $model = EmbedBlock::class;

    public function definition(): array
    {
        return [
            'block_id' => Block::factory()->ofType('embed'),
            'provider' => 'youtube',
            'reference' => Str::lower(Str::random(11)),
            'params' => null,
        ];
    }
}
