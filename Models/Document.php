<?php

declare(strict_types=1);

namespace Studeo\Content\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Studeo\Content\Database\Factories\DocumentFactory;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Support\Tables;

/**
 * @property int $id
 * @property string $documentable_type
 * @property string $documentable_id
 * @property DocumentState $state
 * @property string|null $blueprint_key
 * @property int $version
 * @property Carbon|null $published_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Model|null $documentable
 * @property-read Collection<int, Section> $sections
 */
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    protected $fillable = [
        'documentable_type',
        'documentable_id',
        'state',
        'blueprint_key',
        'version',
        'published_at',
    ];

    public function getTable(): string
    {
        return Tables::name('documents');
    }

    protected function casts(): array
    {
        return [
            'state' => DocumentState::class,
            'version' => 'integer',
            'published_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function documentable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return HasMany<Section, $this>
     */
    public function sections(): HasMany
    {
        return $this->hasMany(Section::class, 'document_id');
    }

    /**
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('state', DocumentState::Published->value);
    }

    /**
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('state', DocumentState::Draft->value);
    }

    /**
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    public function scopeForDocumentable(Builder $query, string $type, string $id): Builder
    {
        return $query->where('documentable_type', $type)
            ->where('documentable_id', $id);
    }

    public function isPublished(): bool
    {
        return $this->state === DocumentState::Published;
    }

    public function isDraft(): bool
    {
        return $this->state === DocumentState::Draft;
    }

    protected static function newFactory(): DocumentFactory
    {
        return DocumentFactory::new();
    }
}
