<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Studeo\Content\Database\Factories\EmbedBlockFactory;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $block_id
 * @property string $provider
 * @property string|null $reference
 * @property array<string, mixed>|null $params
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Block $block
 */
class EmbedBlock extends Model
{
    /** @use HasFactory<EmbedBlockFactory> */
    use HasFactory;

    protected $fillable = [
        'block_id',
        'provider',
        'reference',
        'params',
    ];

    public function getTable(): string
    {
        return Tables::name('embed_blocks');
    }

    protected function casts(): array
    {
        return [
            'block_id' => 'integer',
            'params' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Block, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'block_id');
    }

    protected static function newFactory(): EmbedBlockFactory
    {
        return EmbedBlockFactory::new();
    }
}
