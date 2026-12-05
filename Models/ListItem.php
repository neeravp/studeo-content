<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Studeo\Content\Database\Factories\ListItemFactory;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $list_block_id
 * @property int|null $parent_id
 * @property int $position
 * @property string|null $label
 * @property string|null $body
 * @property string|null $url
 * @property string|null $icon
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read ListBlock $listBlock
 * @property-read ListItem|null $parent
 * @property-read Collection<int, ListItem> $children
 */
class ListItem extends Model
{
    /** @use HasFactory<ListItemFactory> */
    use HasFactory;

    protected $fillable = [
        'list_block_id',
        'parent_id',
        'position',
        'label',
        'body',
        'url',
        'icon',
    ];

    public function getTable(): string
    {
        return Tables::name('list_items');
    }

    protected function casts(): array
    {
        return [
            'list_block_id' => 'integer',
            'parent_id' => 'integer',
            'position' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ListBlock, $this>
     */
    public function listBlock(): BelongsTo
    {
        return $this->belongsTo(ListBlock::class, 'list_block_id');
    }

    /**
     * @return BelongsTo<ListItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<ListItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * @param  Builder<ListItem>  $query
     * @return Builder<ListItem>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }

    /**
     * @param  Builder<ListItem>  $query
     * @return Builder<ListItem>
     */
    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    protected static function newFactory(): ListItemFactory
    {
        return ListItemFactory::new();
    }
}
