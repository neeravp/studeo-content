<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Studeo\Content\Http\ActorContext;
use Studeo\Content\Http\ContentExceptionResponder;
use Symfony\Component\HttpFoundation\Response;

final class RequireContentActor
{
    public function __construct(
        private readonly ActorContext $actorContext,
        private readonly ContentExceptionResponder $responder,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->actorContext->isAuthenticated()) {
            return $this->responder->unauthenticated();
        }

        return $next($request);
    }
}
