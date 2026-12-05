<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as LaravelResponse;
use Studeo\Content\Exceptions\ContentException;
use Studeo\Content\Http\ContentExceptionResponder;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

final class HandleContentExceptions
{
    public function __construct(
        private readonly ContentExceptionResponder $responder,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (ContentException $exception) {
            return $this->responder->fromContentException($exception);
        } catch (AuthorizationException $exception) {
            return $this->responder->fromAuthorizationException($exception);
        }

        return $this->mapResponseException($response) ?? $response;
    }

    private function mapResponseException(Response $response): ?Response
    {
        $exception = $this->extractException($response);

        if ($exception instanceof ContentException) {
            return $this->responder->fromContentException($exception);
        }

        if ($exception instanceof AuthorizationException) {
            return $this->responder->fromAuthorizationException($exception);
        }

        return null;
    }

    private function extractException(Response $response): ?Throwable
    {
        if (! $this->isLaravelResponse($response)) {
            return null;
        }

        /** @var LaravelResponse|JsonResponse $response */
        return $response->exception;
    }

    private function isLaravelResponse(Response $response): bool
    {
        return $response instanceof LaravelResponse || $response instanceof JsonResponse;
    }
}
