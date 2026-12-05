<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\DeleteSectionAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;

final class DestroySectionController
{
    public function __invoke(
        int $section,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        DeleteSectionAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->section($section);
        $action(
            $model,
            $actorContext->requireId(),
            $capabilities->forSection($model),
        );

        return new Response('', 204);
    }
}
