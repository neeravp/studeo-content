<?php

declare(strict_types=1);

namespace Studeo\Content\Exceptions;

final class DuplicateKeyException extends ContentException
{
    public static function forScope(string $scope, string $key): self
    {
        return new self("Content {$scope} key [{$key}] already exists within its parent scope.");
    }
}
