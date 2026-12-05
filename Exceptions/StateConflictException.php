<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

use Studeo\Content\Enums\DocumentState;

final class StateConflictException extends ContentException
{
    public static function documentAlreadyExists(string $documentableType, string $documentableId, DocumentState $state): self
    {
        return new self("A {$state->value} document already exists for {$documentableType} [{$documentableId}].");
    }

    public static function draftNotFound(string $documentableType, string $documentableId): self
    {
        return new self("No active draft document exists for {$documentableType} [{$documentableId}].");
    }

    public static function unexpectedState(DocumentState $expected, DocumentState $actual): self
    {
        return new self("Expected document state [{$expected->value}], got [{$actual->value}].");
    }
}
