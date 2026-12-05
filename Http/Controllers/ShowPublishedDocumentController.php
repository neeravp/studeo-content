<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Http\Requests\DocumentTargetRequest;
use Studeo\Content\Queries\GetPublishedDocumentViewQuery;

final class ShowPublishedDocumentController
{
    public function __invoke(
        DocumentTargetRequest $request,
        GetPublishedDocumentViewQuery $query,
    ): JsonResponse {
        $view = $query(
            $request->documentableType(),
            $request->documentableId(),
            includeHidden: false,
        );

        if ($view === null) {
            throw ContentNotFoundException::document();
        }

        return new JsonResponse(['data' => $view->toArray()]);
    }
}
