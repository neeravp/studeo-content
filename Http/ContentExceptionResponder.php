<?php

declare(strict_types=1);

namespace Studeo\Content\Http;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Studeo\Content\Exceptions\CapabilityViolationException;
use Studeo\Content\Exceptions\ContentException;
use Studeo\Content\Exceptions\ContentMediaException;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\DuplicateKeyException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Exceptions\InvalidEmbedException;
use Studeo\Content\Exceptions\InvalidHierarchyException;
use Studeo\Content\Exceptions\StateConflictException;
use Studeo\Content\Exceptions\UnsupportedBlockTypeException;

final class ContentExceptionResponder
{
    public function fromContentException(ContentException $exception): JsonResponse
    {
        [$status, $code] = $this->mapContentException($exception);

        return $this->jsonError($status, $code, $exception->getMessage());
    }

    public function fromAuthorizationException(AuthorizationException $exception): JsonResponse
    {
        return $this->jsonError(403, 'forbidden', $exception->getMessage());
    }

    public function unauthenticated(): JsonResponse
    {
        return $this->jsonError(401, 'unauthenticated', 'Authentication is required to access this content resource.');
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function mapContentException(ContentException $exception): array
    {
        return match ($exception::class) {
            ContentNotFoundException::class => [404, 'not_found'],
            CapabilityViolationException::class => [403, 'capability_violation'],
            DuplicateKeyException::class => [409, 'duplicate_key'],
            StateConflictException::class => [409, 'state_conflict'],
            InvalidBlueprintException::class => [422, 'invalid_blueprint'],
            InvalidEmbedException::class => [422, 'invalid_embed'],
            InvalidHierarchyException::class => [422, 'invalid_hierarchy'],
            UnsupportedBlockTypeException::class => [422, 'unsupported_block_type'],
            ContentMediaException::class => [422, 'media_error'],
            default => [422, 'content_error'],
        };
    }

    private function jsonError(int $status, string $code, string $message): JsonResponse
    {
        return new JsonResponse([
            'error' => $code,
            'message' => $message,
        ], $status);
    }
}
