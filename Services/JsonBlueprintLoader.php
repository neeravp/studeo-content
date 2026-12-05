<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Filesystem\Filesystem;
use JsonException;
use Studeo\Content\Contracts\BlueprintLoader;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Throwable;

final class JsonBlueprintLoader implements BlueprintLoader
{
    public function __construct(
        private readonly Filesystem $files,
    ) {}

    public function load(string $path): DocumentBlueprint
    {
        if (! $this->files->isFile($path)) {
            throw InvalidBlueprintException::unreadableSource($path, 'file does not exist');
        }

        $decoded = $this->decodeJson($path, $this->readContents($path));

        return DocumentBlueprint::fromArray($decoded);
    }

    private function readContents(string $path): string
    {
        try {
            return $this->files->get($path);
        } catch (Throwable $exception) {
            throw InvalidBlueprintException::unreadableSource($path, $exception->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJson(string $path, string $contents): array
    {
        try {
            $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw InvalidBlueprintException::unreadableSource($path, $exception->getMessage());
        }

        if (! $this->isMappingArray($decoded)) {
            throw InvalidBlueprintException::unreadableSource($path, 'JSON root must be an object');
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function isMappingArray(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }
}
