<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\UpdateBlockAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\UpdateBlockRequest;

final class UpdateBlockController
{
    public function __invoke(
        UpdateBlockRequest $request,
        int $block,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        UpdateBlockAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->block($block);
        $updated = $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forBlock($model),
        );

        return new JsonResponse(['data' => $serializer->block($updated)]);
    }
}
