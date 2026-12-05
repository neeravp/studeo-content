<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\DB;
use Studeo\Content\DocumentView;
use Studeo\Content\Enums\DocumentState;
use Studeo\Content\Models\Document;

final class DocumentViewCache
{
    public function __construct(
        private readonly CacheFactory $cacheFactory,
    ) {}

    public function isEnabled(): bool
    {
        return config('content.cache.enabled', true) === true;
    }

    public function key(
        string $documentableType,
        string $documentableId,
        DocumentState $state,
        bool $includeHidden = false,
    ): string {
        $prefix = $this->prefix();
        $hash = hash('sha256', "{$documentableType}\0{$documentableId}");
        $visibility = $includeHidden ? 'all' : 'visible';

        return "{$prefix}doc:{$hash}:{$state->value}:{$visibility}";
    }

    public function get(
        string $documentableType,
        string $documentableId,
        DocumentState $state,
        bool $includeHidden = false,
    ): ?DocumentView {
        if (! $this->isEnabled()) {
            return null;
        }

        $payload = $this->repository()->get($this->key($documentableType, $documentableId, $state, $includeHidden));

        if (! is_array($payload)) {
            return null;
        }

        /** @var array<string, mixed> $payload */
        return DocumentView::fromArray($payload);
    }

    public function put(DocumentView $view, bool $includeHidden = false): void
    {
        if (! $this->canStore()) {
            return;
        }

        $document = $view->document();
        $key = $this->key(
            $document->documentableType,
            $document->documentableId,
            $document->state,
            $includeHidden,
        );

        $this->repository()->put($key, $view->toArray(), $this->ttl());
    }

    /**
     * @param  Closure(): ?DocumentView  $loader
     */
    public function remember(
        string $documentableType,
        string $documentableId,
        DocumentState $state,
        bool $includeHidden,
        Closure $loader,
    ): ?DocumentView {
        $cached = $this->get($documentableType, $documentableId, $state, $includeHidden);

        if ($cached !== null) {
            return $cached;
        }

        $fresh = $loader();

        if ($fresh !== null) {
            $this->put($fresh, $includeHidden);
        }

        return $fresh;
    }

    public function forgetForDocument(string $documentableType, string $documentableId, DocumentState $state): void
    {
        $store = $this->repository();
        $store->forget($this->key($documentableType, $documentableId, $state, false));
        $store->forget($this->key($documentableType, $documentableId, $state, true));
    }

    public function forgetAllStates(string $documentableType, string $documentableId): void
    {
        $this->forgetForDocument($documentableType, $documentableId, DocumentState::Published);
        $this->forgetForDocument($documentableType, $documentableId, DocumentState::Draft);
    }

    public function scheduleInvalidation(string $documentableType, string $documentableId, DocumentState $state): void
    {
        DB::afterCommit(function () use ($documentableType, $documentableId, $state): void {
            $this->forgetForDocument($documentableType, $documentableId, $state);
        });
    }

    public function scheduleInvalidationForBothStates(string $documentableType, string $documentableId): void
    {
        DB::afterCommit(function () use ($documentableType, $documentableId): void {
            $this->forgetAllStates($documentableType, $documentableId);
        });
    }

    public function scheduleInvalidationForDocumentId(int $documentId): void
    {
        $document = Document::query()
            ->whereKey($documentId)
            ->first(['documentable_type', 'documentable_id', 'state']);

        if ($document === null) {
            return;
        }

        $this->scheduleInvalidation(
            $document->documentable_type,
            $document->documentable_id,
            $document->state,
        );
    }

    private function canStore(): bool
    {
        return $this->isEnabled() && $this->ttl() > 0;
    }

    private function repository(): CacheRepository
    {
        $store = config('content.cache.store');

        if ($this->hasExplicitStore($store)) {
            return $this->cacheFactory->store($store);
        }

        return $this->cacheFactory->store();
    }

    /**
     * @phpstan-assert-if-true non-empty-string $store
     */
    private function hasExplicitStore(mixed $store): bool
    {
        return is_string($store) && $store !== '';
    }

    private function prefix(): string
    {
        $prefix = config('content.cache.prefix', 'studeo_content:');

        return is_string($prefix) ? $prefix : 'studeo_content:';
    }

    private function ttl(): int
    {
        $ttl = config('content.cache.ttl', 3600);

        return is_numeric($ttl) ? (int) $ttl : 3600;
    }
}
