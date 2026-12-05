<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\UploadContentMediaAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\Requests\UploadMediaRequest;

final class UploadMediaController
{
    public function __invoke(
        UploadMediaRequest $request,
        UploadContentMediaAction $action,
        ActorContext $actorContext,
    ): JsonResponse {
        $stored = $action($request->toInput(), $actorContext->requireId());

        return new JsonResponse(['data' => $stored->toArray()], 201);
    }
}
