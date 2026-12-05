<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Controllers;

use Illuminate\Http\Response;
use Studeo\Content\Actions\DiscardDraftAction;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\Requests\DiscardDraftRequest;

final class DiscardDraftController
{
    public function __invoke(
        DiscardDraftRequest $request,
        DiscardDraftAction $action,
        ActorContext $actorContext,
    ): Response {
        $action($request->toInput(), $actorContext->requireId());

        return new Response('', 204);
    }
}
