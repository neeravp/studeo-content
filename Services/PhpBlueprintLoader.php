<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Filesystem\Filesystem;
use Studeo\Content\Contracts\BlueprintLoader;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Throwable;

final class PhpBlueprintLoader implements BlueprintLoader
{
    public function __construct(
        private readonly Filesystem $files,
    ) {}

    public function load(string $path): DocumentBlueprint
    {
        if (! $this->files->isFile($path)) {
            throw InvalidBlueprintException::unreadableSource($path, 'file does not exist');
        }

        return $this->resolveResult($path, $this->requireFile($path));
    }

    private function requireFile(string $path): mixed
    {
        try {
            return $this->files->getRequire($path);
        } catch (Throwable $exception) {
            throw $this->unwrapRequireException($path, $exception);
        }
    }

    private function unwrapRequireException(string $path, Throwable $exception): InvalidBlueprintException
    {
        return $exception instanceof InvalidBlueprintException
            ? $exception
            : InvalidBlueprintException::unreadableSource($path, $exception->getMessage());
    }

    private function resolveResult(string $path, mixed $result): DocumentBlueprint
    {
        if ($result instanceof DocumentBlueprint) {
            return $result;
        }

        if (! is_array($result)) {
            throw InvalidBlueprintException::unreadableSource($path, 'PHP blueprint must return a DocumentBlueprint or array');
        }

        /** @var array<string, mixed> $result */
        return DocumentBlueprint::fromArray($result);
    }
}
