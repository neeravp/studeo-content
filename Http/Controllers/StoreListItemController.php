<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\CreateListItemAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\StoreListItemRequest;

final class StoreListItemController
{
    public function __invoke(
        StoreListItemRequest $request,
        int $block,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        CreateListItemAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $listBlock = $locator->listBlockForBlock($block);
        $item = $action(
            $listBlock,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forListBlock($listBlock),
        );

        return new JsonResponse(['data' => $serializer->listItem($item)], 201);
    }
}
