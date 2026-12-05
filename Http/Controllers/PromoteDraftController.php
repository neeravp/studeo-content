<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\PromoteDraftAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\PromoteDraftRequest;

final class PromoteDraftController
{
    public function __invoke(
        PromoteDraftRequest $request,
        PromoteDraftAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $published = $action($request->toInput(), $actorContext->requireId());

        return new JsonResponse(['data' => $serializer->document($published)]);
    }
}
