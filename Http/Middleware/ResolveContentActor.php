<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Studeo\Content\Contracts\ContentActorResolver;
use Studeo\Content\Http\ActorContext;
use Symfony\Component\HttpFoundation\Response;

final class ResolveContentActor
{
    public function __construct(
        private readonly ContentActorResolver $resolver,
        private readonly ActorContext $actorContext,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $this->actorContext->set($this->resolver->resolveActorId());

        return $next($request);
    }
}
