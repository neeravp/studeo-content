<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Studeo\Content\Database\Factories\ListBlockFactory;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $block_id
 * @property string|null $title
 * @property string|null $intro
 * @property string|null $outro
 * @property string $variant
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Block $block
 * @property-read Collection<int, ListItem> $items
 */
class ListBlock extends Model
{
    /** @use HasFactory<ListBlockFactory> */
    use HasFactory;

    protected $fillable = [
        'block_id',
        'title',
        'intro',
        'outro',
        'variant',
    ];

    public function getTable(): string
    {
        return Tables::name('list_blocks');
    }

    protected function casts(): array
    {
        return [
            'block_id' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Block, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'block_id');
    }

    /**
     * @return HasMany<ListItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ListItem::class, 'list_block_id');
    }

    protected static function newFactory(): ListBlockFactory
    {
        return ListBlockFactory::new();
    }
}
