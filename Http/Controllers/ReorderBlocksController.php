<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\ReorderBlocksAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\Requests\ReorderBlocksRequest;

final class ReorderBlocksController
{
    public function __invoke(
        ReorderBlocksRequest $request,
        int $article,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        ReorderBlocksAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->article($article);
        $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forArticle($model),
        );

        return new Response('', 204);
    }
}
