<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\ContentExceptionResponder;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Models\Document;
use Studeo\Content\Queries\GetDocumentViewByIdQuery;

final class ShowDocumentController
{
    public function __invoke(
        int $document,
        HttpResourceLocator $locator,
        GetDocumentViewByIdQuery $query,
        ActorContext $actorContext,
        ContentExceptionResponder $responder,
    ): JsonResponse {
        $model = $locator->document($document);

        if ($this->isUnauthenticatedDraft($model, $actorContext)) {
            return $responder->unauthenticated();
        }

        $view = $query($model->id, $actorContext->id());

        if ($view === null) {
            throw ContentNotFoundException::document();
        }

        return new JsonResponse(['data' => $view->toArray()]);
    }

    private function isUnauthenticatedDraft(Document $document, ActorContext $actorContext): bool
    {
        return $document->isDraft() && ! $actorContext->isAuthenticated();
    }
}
