<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\StartDraftAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\StartDraftRequest;

final class StartDraftController
{
    public function __invoke(
        StartDraftRequest $request,
        StartDraftAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $draft = $action($request->toInput(), $actorContext->requireId());
        $status = $draft->wasRecentlyCreated ? 201 : 200;

        return new JsonResponse(['data' => $serializer->document($draft)], $status);
    }
}
