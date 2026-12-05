<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Studeo\Content\Database\Factories\TextBlockFactory;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $block_id
 * @property string|null $title
 * @property string $content
 * @property TextFormat $format
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Block $block
 */
class TextBlock extends Model
{
    /** @use HasFactory<TextBlockFactory> */
    use HasFactory;

    protected $fillable = [
        'block_id',
        'title',
        'content',
        'format',
    ];

    public function getTable(): string
    {
        return Tables::name('text_blocks');
    }

    protected function casts(): array
    {
        return [
            'block_id' => 'integer',
            'format' => TextFormat::class,
        ];
    }

    /**
     * @return BelongsTo<Block, $this>
     */
    public function block(): BelongsTo
    {
        return $this->belongsTo(Block::class, 'block_id');
    }

    protected static function newFactory(): TextBlockFactory
    {
        return TextBlockFactory::new();
    }
}
