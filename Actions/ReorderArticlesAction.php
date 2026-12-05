<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\ReorderArticlesInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ArticlesReordered;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\OrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class ReorderArticlesAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly OrderingService $ordering,
        private readonly ContentMutationGuard $guard,
    ) {}

    public function __invoke(
        Section $section,
        ReorderArticlesInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): bool {
        $this->authorize($actorId, $section);
        ($capabilities ?? ContentCapabilities::freeform())->assertCanReorderArticles();

        return DB::transaction(fn (): bool => $this->reorderWithinTransaction($section, $input, $actorId));
    }

    private function authorize(string $actorId, Section $section): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::ArticleReorder, $section);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to reorder content articles.');
        }
    }

    private function reorderWithinTransaction(Section $section, ReorderArticlesInput $input, string $actorId): bool
    {
        $documentId = $this->guard->documentIdForSection($section->id);
        $changed = $this->ordering->reorderArticles($section->id, $input->article_ids);

        if (! $changed) {
            return false;
        }

        $this->guard->incrementDocumentVersion($documentId);
        $this->dispatchReorderedEvent($section->id, $documentId, $input->article_ids, $actorId);

        return true;
    }

    /**
     * @param  list<int>  $articleIds
     */
    private function dispatchReorderedEvent(int $sectionId, int $documentId, array $articleIds, string $actorId): void
    {
        DB::afterCommit(fn () => $this->events->dispatch(new ArticlesReordered(
            sectionId: $sectionId,
            documentId: $documentId,
            articleIds: $articleIds,
            actorId: $actorId,
        )));
    }
}
