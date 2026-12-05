<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\DeleteDocumentAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpResourceLocator;

final class DestroyDocumentController
{
    public function __invoke(
        int $document,
        HttpResourceLocator $locator,
        DeleteDocumentAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->document($document);
        $action($model, $actorContext->requireId());

        return new Response('', 204);
    }
}
