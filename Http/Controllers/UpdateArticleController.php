<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\UpdateArticleAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\UpdateArticleRequest;

final class UpdateArticleController
{
    public function __invoke(
        UpdateArticleRequest $request,
        int $article,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        UpdateArticleAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->article($article);
        $updated = $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forArticle($model),
        );

        return new JsonResponse(['data' => $serializer->article($updated)]);
    }
}
