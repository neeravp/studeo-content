<?php

declare(strict_types=1);

namespace Studeo\Content\Actions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Studeo\Content\Contracts\ContentAuthorizationContext;
use Studeo\Content\Contracts\ContentAuthorizer;
use Studeo\Content\Data\StampRepeatableArticleInput;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Enums\ContentAbility;
use Studeo\Content\Events\RepeatableArticleStamped;
use Studeo\Content\Models\Article;
use Studeo\Content\Models\Section;
use Studeo\Content\Services\RepeatableArticleStamper;
use Studeo\Content\Support\ContentCapabilities;

final class StampRepeatableArticleAction
{
    public function __construct(
        private readonly ContentAuthorizer $authorizer,
        private readonly Dispatcher $events,
        private readonly RepeatableArticleStamper $stamper,
    ) {}

    public function __invoke(
        Section $section,
        StampRepeatableArticleInput $input,
        string $actorId,
        ?DocumentBlueprint $blueprint = null,
        ?ContentCapabilities $capabilities = null,
    ): Article {
        $this->authorize($actorId, $section);

        return DB::transaction(fn (): Article => $this->stampWithinTransaction($section, $input, $actorId, $blueprint, $capabilities));
    }

    private function authorize(string $actorId, Section $section): void
    {
        $context = new ContentAuthorizationContext($actorId, ContentAbility::ArticleCreate, $section);

        if (! $this->authorizer->allows($context)) {
            throw new AuthorizationException('You are not authorized to stamp repeatable content articles.');
        }
    }

    private function stampWithinTransaction(
        Section $section,
        StampRepeatableArticleInput $input,
        string $actorId,
        ?DocumentBlueprint $blueprint,
        ?ContentCapabilities $capabilities,
    ): Article {
        $stamped = $this->stamper->stamp($section, $input, $blueprint, $capabilities);
        $article = $stamped['article'];

        DB::afterCommit(fn () => $this->events->dispatch(new RepeatableArticleStamped(
            articleId: $article->id,
            sectionId: $article->section_id,
            documentId: $stamped['documentId'],
            blueprintKey: $stamped['blueprintKey'],
            sectionKey: $stamped['sectionKey'],
            articleKey: $article->key,
            position: $article->position,
            createdBlocks: $stamped['createdBlocks'],
            actorId: $actorId,
        )));

        return $article;
    }
}
