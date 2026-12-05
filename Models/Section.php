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
use Studeo\Content\Database\Factories\SectionFactory;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property int $document_id
 * @property string|null $key
 * @property int $position
 * @property string|null $eyebrow
 * @property string|null $heading
 * @property string|null $subheading
 * @property string|null $icon
 * @property string|null $variant
 * @property bool $is_visible
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Document $document
 * @property-read Collection<int, Article> $articles
 */
class Section extends Model
{
    /** @use HasFactory<SectionFactory> */
    use HasFactory;

    protected $fillable = [
        'document_id',
        'key',
        'position',
        'eyebrow',
        'heading',
        'subheading',
        'icon',
        'variant',
        'is_visible',
    ];

    public function getTable(): string
    {
        return Tables::name('sections');
    }

    protected function casts(): array
    {
        return [
            'document_id' => 'integer',
            'position' => 'integer',
            'is_visible' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'document_id');
    }

    /**
     * @return HasMany<Article, $this>
     */
    public function articles(): HasMany
    {
        return $this->hasMany(Article::class, 'section_id');
    }

    /**
     * @param  Builder<Section>  $query
     * @return Builder<Section>
     */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }

    /**
     * @param  Builder<Section>  $query
     * @return Builder<Section>
     */
    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('is_visible', true);
    }

    protected static function newFactory(): SectionFactory
    {
        return SectionFactory::new();
    }
}
