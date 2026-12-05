<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\UpdateListItemAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\UpdateListItemRequest;

final class UpdateListItemController
{
    public function __invoke(
        UpdateListItemRequest $request,
        int $listItem,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        UpdateListItemAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->listItem($listItem);
        $updated = $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forListItem($model),
        );

        return new JsonResponse(['data' => $serializer->listItem($updated)]);
    }
}
