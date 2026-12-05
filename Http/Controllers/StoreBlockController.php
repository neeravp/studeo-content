<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\CreateBlockAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\StoreBlockRequest;

final class StoreBlockController
{
    public function __invoke(
        StoreBlockRequest $request,
        int $article,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        CreateBlockAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->article($article);
        $block = $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forArticle($model),
        );

        return new JsonResponse(['data' => $serializer->block($block)], 201);
    }
}
