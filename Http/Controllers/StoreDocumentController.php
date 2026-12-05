<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\CreateDocumentAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\StoreDocumentRequest;

final class StoreDocumentController
{
    public function __invoke(
        StoreDocumentRequest $request,
        CreateDocumentAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $document = $action($request->toInput(), $actorContext->requireId());

        return new JsonResponse(['data' => $serializer->document($document)], 201);
    }
}
