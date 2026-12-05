<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Studeo\Content\Database\Factories\ImageBlockFactory;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $block_id
 * @property string|null $media_ref
 * @property string|null $media_preset
 * @property string|null $title
 * @property string $alt_text
 * @property string|null $caption
 * @property string|null $link_url
 * @property float|null $focal_x
 * @property float|null $focal_y
 * @property string|null $frame
 * @property bool $lightbox
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Block $block
 */
class ImageBlock extends Model
{
    /** @use HasFactory<ImageBlockFactory> */
    use HasFactory;

    protected $fillable = [
        'block_id',
        'media_ref',
        'media_preset',
        'title',
        'alt_text',
        'caption',
        'link_url',
        'focal_x',
        'focal_y',
        'frame',
        'lightbox',
    ];

    public function getTable(): string
    {
        return Tables::name('image_blocks');
    }

    protected function casts(): array
    {
        return [
            'block_id' => 'integer',
            'focal_x' => 'float',
            'focal_y' => 'float',
            'lightbox' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Block, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'block_id');
    }

    protected static function newFactory(): ImageBlockFactory
    {
        return ImageBlockFactory::new();
    }
}
