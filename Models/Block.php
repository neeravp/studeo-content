<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Studeo\Content\Database\Factories\BlockFactory;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $article_id
 * @property string $type
 * @property string $slot
 * @property string|null $key
 * @property int $position
 * @property bool $is_visible
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Article $article
 * @property-read TextBlock|null $textBlock
 * @property-read ListBlock|null $listBlock
 * @property-read ImageBlock|null $imageBlock
 * @property-read CtaBlock|null $ctaBlock
 * @property-read EmbedBlock|null $embedBlock
 */
class Block extends Model
{
    /** @use HasFactory<BlockFactory> */
    use HasFactory;

    protected $fillable = [
        'article_id',
        'type',
        'slot',
        'key',
        'position',
        'is_visible',
    ];

    public function getTable(): string
    {
        return Tables::name('blocks');
    }

    protected function casts(): array
    {
        return [
            'article_id' => 'integer',
            'position' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Article, $this>
     */
    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class, 'article_id');
    }

    /**
     * @return HasOne<TextBlock, $this>
     */
    public function textBlock(): HasOne
    {
        return $this->hasOne(TextBlock::class, 'block_id');
    }

    /**
     * @return HasOne<ListBlock, $this>
     */
    public function listBlock(): HasOne
    {
        return $this->hasOne(ListBlock::class, 'block_id');
    }

    /**
     * @return HasOne<ImageBlock, $this>
     */
    public function imageBlock(): HasOne
    {
        return $this->hasOne(ImageBlock::class, 'block_id');
    }

    /**
     * @return HasOne<CtaBlock, $this>
     */
    public function ctaBlock(): HasOne
    {
        return $this->hasOne(CtaBlock::class, 'block_id');
    }

    /**
     * @return HasOne<EmbedBlock, $this>
     */
    public function embedBlock(): HasOne
    {
        return $this->hasOne(EmbedBlock::class, 'block_id');
    }

    /**
     * @param  Builder<Block>  $query
     * @return Builder<Block>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }

    /**
     * @param  Builder<Block>  $query
     * @return Builder<Block>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    /**
     * @param  Builder<Block>  $query
     * @return Builder<Block>
     */
    public function scopeInSlot(Builder $query, string $slot): Builder
    {
        return $query->where('slot', $slot);
    }

    protected static function newFactory(): BlockFactory
    {
        return BlockFactory::new();
    }
}
