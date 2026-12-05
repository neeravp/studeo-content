<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\UpdateArticleInput;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\ArticleUpdated;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Models\Article;
use Studeo\Content\Services\BlueprintFieldGuard;
use Studeo\Content\Services\ContentInputValidator;
use Studeo\Content\Services\ContentMutationGuard;
use Studeo\Content\Support\ContentCapabilities;

final class UpdateArticleAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly ContentInputValidator $validator,
        private readonly ContentMutationGuard $guard,
        private readonly BlueprintFieldGuard $fieldGuard,
    ) {}

    public function __invoke(
        Article $article,
        UpdateArticleInput $input,
        string $actorId,
        ?ContentCapabilities $capabilities = null,
    ): Article {
        $this->authorize($actorId, $article);
        $policy = $capabilities ?? ContentCapabilities::freeform();
        $policy->assertCanEditContent();

        $provided = $this->extractProvidedFields($input);
        $this->validator->validateArticleFields($provided, partial: true);

        return DB::transaction(fn (): Article => $this->updateWithinTransaction($article, $input, $provided, $policy, $actorId));
    }

    private function authorize(string $actorId, Article $article): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::ArticleUpdate, $article);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to update content articles.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function extractProvidedFields(UpdateArticleInput $input): array
    {
        return array_filter(
            $input->toArray(),
            static fn (mixed $value, string $field): bool => $input->has($field),
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    private function updateWithinTransaction(
        Article $article,
        UpdateArticleInput $input,
        array $provided,
        ContentCapabilities $policy,
        string $actorId,
    ): Article {
        $locked = Article::query()->whereKey($article->id)->lockForUpdate()->first();

        if ($locked === null) {
            throw ContentNotFoundException::article();
        }

        $this->guardFieldPolicies($locked, $input, $policy, $provided);
        $locked->fill($provided);

        if (! $locked->isDirty()) {
            return $locked;
        }

        return $this->persistAndDispatch($locked, $actorId);
    }

    /**
     * @param  array<string, mixed>  $provided
     */
    private function guardFieldPolicies(Article $locked, UpdateArticleInput $input, ContentCapabilities $policy, array $provided): void
    {
        $this->guardVisibilityChange($locked, $input, $policy);
        $this->guardLayoutChange($locked, $input, $policy);
        $this->guardVariantAndKeyChanges($locked, $input, $policy);
        $this->fieldGuard->assertArticleFieldsAllowed($locked, $provided);
    }

    private function guardVisibilityChange(Article $locked, UpdateArticleInput $input, ContentCapabilities $policy): void
    {
        if ($this->isChangingVisibility($input, $locked)) {
            $policy->assertCanToggleVisibility();
        }
    }

    private function isChangingVisibility(UpdateArticleInput $input, Article $locked): bool
    {
        return $input->has('is_visible') && (bool) $input->is_visible !== $locked->is_visible;
    }

    private function guardLayoutChange(Article $locked, UpdateArticleInput $input, ContentCapabilities $policy): void
    {
        if (! $this->isChangingLayout($input, $locked)) {
            return;
        }

        $policy->assertCanChangeArticleLayout();
        $policy->assertLayoutAllowed((string) $input->layout);
    }

    private function guardVariantAndKeyChanges(Article $locked, UpdateArticleInput $input, ContentCapabilities $policy): void
    {
        if ($this->isChangingVariant($input, $locked)) {
            $policy->assertVariantAllowed($input->variant);
        }

        if ($this->isChangingKey($input, $locked)) {
            $this->guard->assertUniqueArticleKey($locked->section_id, $input->key, $locked->id);
        }
    }

    private function isChangingLayout(UpdateArticleInput $input, Article $locked): bool
    {
        return $input->has('layout') && $input->layout !== $locked->layout;
    }

    private function isChangingVariant(UpdateArticleInput $input, Article $locked): bool
    {
        return $input->has('variant') && $input->variant !== $locked->variant;
    }

    private function isChangingKey(UpdateArticleInput $input, Article $locked): bool
    {
        return $input->has('key') && $input->key !== $locked->key;
    }

    private function persistAndDispatch(Article $locked, string $actorId): Article
    {
        $documentId = $this->guard->documentIdForSection($locked->section_id);
        $locked->save();
        $this->guard->incrementDocumentVersion($documentId);

        DB::afterCommit(fn () => $this->events->dispatch(new ArticleUpdated(
            articleId: $locked->id,
            sectionId: $locked->section_id,
            documentId: $documentId,
            key: $locked->key,
            actorId: $actorId,
        )));

        return $locked;
    }
}
