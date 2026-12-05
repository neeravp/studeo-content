<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\DeleteListItemAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;

final class DestroyListItemController
{
    public function __invoke(
        int $listItem,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        DeleteListItemAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->listItem($listItem);
        $action(
            $model,
            $actorContext->requireId(),
            $capabilities->forListItem($model),
        );

        return new Response('', 204);
    }
}
