<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Closure;
use Studeo\Content\DocumentBlueprint;
use Studeo\Content\Exceptions\ContentNotFoundException;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Support\Blueprints\BlueprintSchema;
use Studeo\Content\Support\ContentCapabilities;

final class BlueprintRegistry
{
    /** @var array<string, DocumentBlueprint> */
    private array $blueprints = [];

    /** @var array<string, Closure(): DocumentBlueprint> */
    private array $loaders = [];

    public function register(DocumentBlueprint $blueprint): void
    {
        $key = $blueprint->key();

        if ($this->has($key)) {
            throw InvalidBlueprintException::duplicateKey('blueprint', $key);
        }

        $this->blueprints[$key] = $blueprint;
    }

    /**
     * @param  Closure(): DocumentBlueprint  $loader
     */
    public function registerLazy(string $key, Closure $loader): void
    {
        BlueprintSchema::assertBlueprintKey($key);

        if ($this->has($key)) {
            throw InvalidBlueprintException::duplicateKey('blueprint', $key);
        }

        $this->loaders[$key] = $loader;
    }

    public function has(string $key): bool
    {
        return isset($this->blueprints[$key]) || isset($this->loaders[$key]);
    }

    public function get(string $key): DocumentBlueprint
    {
        if (isset($this->blueprints[$key])) {
            return $this->blueprints[$key];
        }

        if (isset($this->loaders[$key])) {
            return $this->resolveLazy($key);
        }

        throw ContentNotFoundException::blueprint($key);
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_values(array_unique([
            ...array_keys($this->blueprints),
            ...array_keys($this->loaders),
        ]));
    }

    /**
     * @return list<DocumentBlueprint>
     */
    public function all(): array
    {
        return array_map(
            fn (string $key): DocumentBlueprint => $this->get($key),
            $this->keys(),
        );
    }

    public function capabilitiesFor(?string $blueprintKey): ContentCapabilities
    {
        if (! $this->hasRegisteredKey($blueprintKey)) {
            return ContentCapabilities::freeform();
        }

        /** @var non-empty-string $blueprintKey */
        return $this->get($blueprintKey)->getCapabilities();
    }

    public function sectionCapabilitiesFor(?string $blueprintKey, ?string $sectionKey): ContentCapabilities
    {
        if (! $this->hasRegisteredKey($blueprintKey)) {
            return ContentCapabilities::freeform();
        }

        /** @var non-empty-string $blueprintKey */
        $blueprint = $this->get($blueprintKey);
        $section = $sectionKey === null ? null : $blueprint->findSection($sectionKey);

        return $section === null
            ? $blueprint->getCapabilities()
            : $section->resolvedCapabilities($blueprint->getCapabilities());
    }

    private function resolveLazy(string $key): DocumentBlueprint
    {
        $loader = $this->loaders[$key];
        $blueprint = $loader();

        if (! $this->isMatchingBlueprint($blueprint, $key)) {
            throw InvalidBlueprintException::invalidShape("Lazy loader for [{$key}] returned mismatched blueprint");
        }

        unset($this->loaders[$key]);
        $this->blueprints[$key] = $blueprint;

        return $blueprint;
    }

    /**
     * @phpstan-assert-if-true DocumentBlueprint $blueprint
     */
    private function isMatchingBlueprint(mixed $blueprint, string $key): bool
    {
        return $blueprint instanceof DocumentBlueprint && $blueprint->key() === $key;
    }

    /**
     * @phpstan-assert-if-true non-empty-string $blueprintKey
     */
    private function hasRegisteredKey(?string $blueprintKey): bool
    {
        return $blueprintKey !== null && $blueprintKey !== '' && $this->has($blueprintKey);
    }
}
