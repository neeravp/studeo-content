<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ArticleCreated;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Services\OrderingService;
use Studeo\Content\Support\ContentCapabilities;

final class CreateArticleAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly OrderingService $ordering,
    ) {}

    public function __invoke(
        Section $section,
        CreateArticleInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): Article {
        $this->authorize($actorId, $section);
        $policy = $capabilities ?? ContentCapabilities::freeform();
        $this->assertCapabilities($policy, $input);
        $this->validator->validateArticleFields($input->toArray());

        return DB::transaction(fn (): Article => $this->createWithinTransaction($section, $input, $policy, $actorId));
    }

    private function authorize(string $actorId, Section $section): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::ArticleCreate, $section);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to create content articles.');
        }
    }

    private function assertCapabilities(ContentCapabilities $policy, CreateArticleInput $input): void
    {
        $policy->assertCanAddArticles();
        $policy->assertLayoutAllowed($input->layout);
        $policy->assertVariantAllowed($input->variant);
    }

    private function createWithinTransaction(
        Section $section,
        CreateArticleInput $input,
        ContentCapabilities $policy,
        string $actorId,
    ): Article {
        $documentId = $this->guard->documentIdForSection($section->id);
        $existingIds = $this->ordering->lockArticleIds($section->id);
        $policy->assertCanAddArticles(count($existingIds));
        $this->guard->assertUniqueArticleKey($section->id, $input->key);

        $article = $this->persistArticle($section->id, $input, count($existingIds));
        $this->ordering->placeArticle($section->id, $article->id, $existingIds, $input->position);
        $this->guard->incrementDocumentVersion($documentId);

        return $this->finalizeCreatedArticle($article, $documentId, $actorId);
    }

    private function persistArticle(int $sectionId, CreateArticleInput $input, int $position): Article
    {
        return Article::query()->create([
            'section_id' => $sectionId,
            'key' => $input->key,
            'position' => $position,
            'layout' => $input->layout,
            'variant' => $input->variant,
            'eyebrow' => $input->eyebrow,
            'heading' => $input->heading,
            'subheading' => $input->subheading,
            'icon' => $input->icon,
            'is_visible' => $input->is_visible,
        ]);
    }

    private function finalizeCreatedArticle(Article $article, int $documentId, string $actorId): Article
    {
        $fresh = $article->fresh() ?? $article;

        DB::afterCommit(fn () => $this->events->dispatch(new ArticleCreated(
            articleId: $fresh->id,
            sectionId: $fresh->section_id,
            documentId: $documentId,
            key: $fresh->key,
            position: $fresh->position,
            actorId: $actorId,
        )));

        return $fresh;
    }
}
