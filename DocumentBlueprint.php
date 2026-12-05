<?php

declare(strict_types=1);

namespace Studeo\Content;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;
use Studeo\Content\Exceptions\InvalidBlueprintException;
use Studeo\Content\Support\Blueprints\BlueprintCapabilitiesCodec;
use Studeo\Content\Support\Blueprints\BlueprintHydrator;
use Studeo\Content\Support\Blueprints\BlueprintSchema;
use Studeo\Content\Support\Blueprints\SectionBlueprint;
use Studeo\Content\Support\ContentCapabilities;

/**
 * @implements Arrayable<string, mixed>
 */
final class DocumentBlueprint implements Arrayable, JsonSerializable
{
    private ContentCapabilities $capabilities;

    private bool $restrictsFieldsToDeclared = false;

    /** @var array<string, SectionBlueprint> */
    private array $sections = [];

    private function __construct(
        private readonly string $key,
    ) {
        BlueprintSchema::assertBlueprintKey($key);
        $this->capabilities = ContentCapabilities::locked();
    }

    public static function make(string $key): self
    {
        return new self($key);
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    public static function fromArray(array $definition): self
    {
        $key = BlueprintSchema::requireString($definition, 'key', 'Blueprint');
        $blueprint = self::make($key);
        self::applyDocumentCapabilities($blueprint, $definition);
        self::applyDocumentSections($blueprint, $definition);

        return $blueprint;
    }

    public function capabilities(ContentCapabilities $capabilities): self
    {
        $this->capabilities = $capabilities;

        return $this;
    }

    public function restrictFieldsToDeclared(bool $restrict = true): self
    {
        $this->restrictsFieldsToDeclared = $restrict;

        return $this;
    }

    /**
     * @param  callable(SectionBlueprint): void  $configure
     */
    public function section(string $key, callable $configure): self
    {
        if (isset($this->sections[$key])) {
            throw InvalidBlueprintException::duplicateKey('section', $key);
        }

        $section = new SectionBlueprint($key);
        $configure($section);
        $this->sections[$key] = $section;

        return $this;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function getCapabilities(): ContentCapabilities
    {
        return $this->capabilities;
    }

    public function restrictsFieldsToDeclared(): bool
    {
        return $this->restrictsFieldsToDeclared;
    }

    /**
     * @return list<SectionBlueprint>
     */
    public function sections(): array
    {
        return array_values($this->sections);
    }

    public function findSection(string $key): ?SectionBlueprint
    {
        return $this->sections[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'capabilities' => BlueprintCapabilitiesCodec::toArray($this->capabilities),
            'restrict_fields_to_declared' => $this->restrictsFieldsToDeclared,
            'sections' => array_map(static fn (SectionBlueprint $section): array => $section->toArray(), $this->sections()),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function applyDocumentCapabilities(self $blueprint, array $definition): void
    {
        if (self::isMissingOrNull($definition, 'capabilities')) {
            return;
        }

        $capabilities = BlueprintSchema::optionalAssoc($definition, 'capabilities', 'Blueprint');
        $blueprint->capabilities(BlueprintCapabilitiesCodec::fromArray($capabilities));
        $blueprint->restrictFieldsToDeclared(BlueprintSchema::optionalBool($definition, 'restrict_fields_to_declared', false, 'Blueprint'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function isMissingOrNull(array $data, string $key): bool
    {
        return ! array_key_exists($key, $data) || $data[$key] === null;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function applyDocumentSections(self $blueprint, array $definition): void
    {
        $sections = BlueprintSchema::optionalAssocList($definition, 'sections', 'Blueprint');

        foreach ($sections as $sectionData) {
            $key = BlueprintSchema::requireString($sectionData, 'key', 'Section');
            $blueprint->section($key, static fn (SectionBlueprint $section) => BlueprintHydrator::hydrateSection($section, $sectionData));
        }
    }
}
