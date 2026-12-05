<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\UpdateSectionAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\UpdateSectionRequest;

final class UpdateSectionController
{
    public function __invoke(
        UpdateSectionRequest $request,
        int $section,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        UpdateSectionAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->section($section);
        $updated = $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forSection($model),
        );

        return new JsonResponse(['data' => $serializer->section($updated)]);
    }
}
