<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\CreateArticleAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\StoreArticleRequest;

final class StoreArticleController
{
    public function __invoke(
        StoreArticleRequest $request,
        int $section,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        CreateArticleAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->section($section);
        $article = $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forSection($model),
        );

        return new JsonResponse(['data' => $serializer->article($article)], 201);
    }
}
