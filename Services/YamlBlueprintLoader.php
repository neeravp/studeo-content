<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Filesystem\Filesystem;
use Studeo\Content\Contracts\BlueprintLoader;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Throwable;

final class YamlBlueprintLoader implements BlueprintLoader
{
    public function __construct(
        private readonly Filesystem $files,
    ) {}

    public function load(string $path): DocumentBlueprint
    {
        if (! $this->files->isFile($path)) {
            throw InvalidBlueprintException::unreadableSource($path, 'file does not exist');
        }

        $parsed = $this->parseYaml($path, $this->readContents($path));

        return DocumentBlueprint::fromArray($parsed);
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
    private function parseYaml(string $path, string $contents): array
    {
        try {
            $parsed = Yaml::parse($contents);
        } catch (ParseException $exception) {
            throw InvalidBlueprintException::unreadableSource($path, $exception->getMessage());
        }

        if (! $this->isMappingArray($parsed)) {
            throw InvalidBlueprintException::unreadableSource($path, 'YAML root must be a mapping');
        }

        /** @var array<string, mixed> $parsed */
        return $parsed;
    }

    private function isMappingArray(mixed $value): bool
    {
        return is_array($value) && ($value === [] || ! array_is_list($value));
    }
}
