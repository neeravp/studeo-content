<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\DeleteArticleAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;

final class DestroyArticleController
{
    public function __invoke(
        int $article,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        DeleteArticleAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->article($article);
        $action(
            $model,
            $actorContext->requireId(),
            $capabilities->forArticle($model),
        );

        return new Response('', 204);
    }
}
