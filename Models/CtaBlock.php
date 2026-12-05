<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Studeo\Content\Database\Factories\CtaBlockFactory;
use Studeo\Content\Enums\CtaTarget;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $block_id
 * @property string $label
 * @property string $url
 * @property CtaTarget|null $target
 * @property string|null $variant
 * @property string|null $icon
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Block $block
 */
class CtaBlock extends Model
{
    /** @use HasFactory<CtaBlockFactory> */
    use HasFactory;

    protected $fillable = [
        'block_id',
        'label',
        'url',
        'target',
        'variant',
        'icon',
    ];

    public function getTable(): string
    {
        return Tables::name('cta_blocks');
    }

    protected function casts(): array
    {
        return [
            'block_id' => 'integer',
            'target' => CtaTarget::class,
        ];
    }

    /**
     * @return BelongsTo<Block, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'block_id');
    }

    protected static function newFactory(): CtaBlockFactory
    {
        return CtaBlockFactory::new();
    }
}
