<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\StampRepeatableArticleAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\StampRepeatableArticleRequest;

final class StampRepeatableArticleController
{
    public function __invoke(
        StampRepeatableArticleRequest $request,
        int $section,
        HttpResourceLocator $locator,
        StampRepeatableArticleAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->section($section);
        $article = $action($model, $request->toInput(), $actorContext->requireId());

        return new JsonResponse(['data' => $serializer->article($article)], 201);
    }
}
