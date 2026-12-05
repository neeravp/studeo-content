<?php

declare(strict_types=1);

namespace Studeo\Content\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Models\Document;

/**
 * @extends Factory<Document>
 */
class DocumentFactory extends Factory
{
    protected $model = Document::class;

    public function definition(): array
    {
        return [
            'documentable_type' => 'page',
            'documentable_id' => Str::uuid()->toString(),
            'state' => DocumentState::Published,
            'blueprint_key' => null,
            'version' => 1,
            'published_at' => now(),
        ];
    }

    public function published(): static
    {
        return $this->state([
            'state' => DocumentState::Published,
            'published_at' => now(),
        ]);
    }

    public function draft(): static
    {
        return $this->state([
            'state' => DocumentState::Draft,
            'published_at' => null,
        ]);
    }

    public function forDocumentable(string $type, string $id): static
    {
        return $this->state([
            'documentable_type' => $type,
            'documentable_id' => $id,
        ]);
    }

    public function withBlueprint(string $key): static
    {
        return $this->state([
            'blueprint_key' => $key,
        ]);
    }
}
