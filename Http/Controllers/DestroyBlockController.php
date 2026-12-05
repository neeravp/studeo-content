<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\DeleteBlockAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;

final class DestroyBlockController
{
    public function __invoke(
        int $block,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        DeleteBlockAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->block($block);
        $action(
            $model,
            $actorContext->requireId(),
            $capabilities->forBlock($model),
        );

        return new Response('', 204);
    }
}
