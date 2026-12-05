<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\ReorderListItemsAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\Requests\ReorderListItemsRequest;

final class ReorderListItemsController
{
    public function __invoke(
        ReorderListItemsRequest $request,
        int $block,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        ReorderListItemsAction $action,
        ActorContext $actorContext,
    ): Response {
        $listBlock = $locator->listBlockForBlock($block);
        $action(
            $listBlock,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forListBlock($listBlock),
        );

        return new Response('', 204);
    }
}
