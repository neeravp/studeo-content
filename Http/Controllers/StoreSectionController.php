<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Studeo\Content\Actions\CreateSectionAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\HttpResourceSerializer;
use Studeo\Content\Http\Requests\StoreSectionRequest;

final class StoreSectionController
{
    public function __invoke(
        StoreSectionRequest $request,
        int $document,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        CreateSectionAction $action,
        ActorContext $actorContext,
        HttpResourceSerializer $serializer,
    ): JsonResponse {
        $model = $locator->document($document);
        $section = $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forDocument($model),
        );

        return new JsonResponse(['data' => $serializer->section($section)], 201);
    }
}
