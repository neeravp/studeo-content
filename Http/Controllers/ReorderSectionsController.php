<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\ReorderSectionsAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\HttpCapabilitiesResolver;
use Studeo\Content\Http\HttpResourceLocator;
use Studeo\Content\Http\Requests\ReorderSectionsRequest;

final class ReorderSectionsController
{
    public function __invoke(
        ReorderSectionsRequest $request,
        int $document,
        HttpResourceLocator $locator,
        HttpCapabilitiesResolver $capabilities,
        ReorderSectionsAction $action,
        ActorContext $actorContext,
    ): Response {
        $model = $locator->document($document);
        $action(
            $model,
            $request->toInput(),
            $actorContext->requireId(),
            $capabilities->forDocument($model),
        );

        return new Response('', 204);
    }
}
