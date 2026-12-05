<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\ReorderArticlesAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\Requests\ReorderArticlesRequest;

final class ReorderArticlesController
{
    public function __invoke(
        ReorderArticlesRequest $request,
        int $section,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        ReorderArticlesAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->section($section);
        $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forSection($model),
        );

        return new Response('', 204);
    }
}
