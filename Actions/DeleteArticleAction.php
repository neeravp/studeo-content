<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ArticleDeleted;
use Studeo\Content\Models\Article;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\MediaReferenceCleanupService;
use Studeo\Content\Services\OrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class DeleteArticleAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly OrderingService $ordering,
        private readonly ContentMutationGuard $guard,
        private readonly MediaReferenceCleanupService $mediaCleanup,
    ) {}

    public function __invoke(
        Article $article,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $article);
        $policy = $capabilities ?? ContentCapabilities::freeform();
        $policy->assertCanDeleteArticles();

        return DB::transaction(fn (): bool => $this->deleteWithinTransaction($article, $policy, $actorId));
    }

    private function authorize(string $actorId, Article $article): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::ArticleDelete, $article);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to delete content articles.');
        }
    }

    private function deleteWithinTransaction(Article $article, ContentCapabilities $policy, string $actorId): bool
    {
        $siblingIds = $this->ordering->lockArticleIds($article->section_id);

        if (! in_array($article->id, $siblingIds, true)) {
            return false;
        }

        $policy->assertCanDeleteArticles(count($siblingIds));
        $locked = Article::query()->whereKey($article->id)->lockForUpdate()->first();

        return $locked === null ? false : $this->purgeAndCompact($locked, $actorId);
    }

    private function purgeAndCompact(Article $locked, string $actorId): bool
    {
        $documentId = $this->guard->documentIdForSection($locked->section_id);
        $event = new ArticleDeleted($locked->id, $locked->section_id, $documentId, $locked->key, $actorId);
        $mediaSnapshot = $this->mediaCleanup->snapshotForArticle($locked->id);

        $locked->delete();
        $this->afterArticleDeleted($event, $mediaSnapshot);

        return true;
    }

    /**
     * @param  list<array{media_ref: string, media_preset: string|null}>  $mediaSnapshot
     */
    private function afterArticleDeleted(ArticleDeleted $event, array $mediaSnapshot): void
    {
        $this->ordering->compactArticles($event->sectionId);
        $this->guard->incrementDocumentVersion($event->documentId);
        $this->mediaCleanup->scheduleCleanup($mediaSnapshot);
        DB::afterCommit(fn () => $this->events->dispatch($event));
    }
}
