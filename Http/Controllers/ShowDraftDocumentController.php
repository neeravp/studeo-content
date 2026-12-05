<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\Requests\DocumentTargetRequest;
use Studeo\Content\Queries\GetDraftDocumentViewQuery;

final class ShowDraftDocumentController
{
    public function __invoke(
        DocumentTargetRequest $request,
        GetDraftDocumentViewQuery $query,
        ActorContext $actorContext,
    ): JsonResponse {
        $view = $query(
            $request->documentableType(),
            $request->documentableId(),
            $actorContext->requireId(),
            $request->includeHidden(true),
        );

        if ($view === null) {
            throw ContentNotFoundException::document();
        }

        return new JsonResponse(['data' => $view->toArray()]);
    }
}
