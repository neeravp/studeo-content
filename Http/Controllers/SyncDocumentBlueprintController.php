<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\SyncDocumentBlueprintAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\Requests\SyncDocumentBlueprintRequest;

final class SyncDocumentBlueprintController
{
    public function __invoke(
        SyncDocumentBlueprintRequest $request,
        int $document,
        HttpResourceLocator $locator,
        SyncDocumentBlueprintAction $action,
        ActorContext $actorContext,
    ): JsonResponse {
        $model = $locator->document($document);
        $result = $action($model, $request->toInput(), $actorContext->requireId());

        return new JsonResponse(['data' => $result->toArray()]);
    }
}
