<?php

declare(strict_types=1);

namespace Studeo\Content\Support\Blueprints;

final readonly class BlockBlueprint
{
    /** @var array<string, mixed> */
    public array $defaults;

    /** @var list<string>|null */
    public ?array $editableFields;

    /**
     * @param  array<string, mixed>  $defaults
     * @param  list<string>|null  $editableFields
     */
    public function __construct(
        public string $type,
        public string $key,
        public string $slot = 'default',
        array $defaults = [],
        public bool $isVisible = true,
        ?array $editableFields = null,
    ) {
        BlueprintSchema::assertBlockType($type);
        BlueprintSchema::assertSegmentKey($key);
        BlueprintSchema::assertSlotName($slot);

        $this->defaults = BlueprintSchema::normalizeBlockDefaults($type, $defaults);
        $this->editableFields = BlueprintFieldSchema::normalizeBlockFields($type, $editableFields);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'type' => $this->type,
            'key' => $this->key,
            'slot' => $this->slot,
            'defaults' => $this->defaults,
            'is_visible' => $this->isVisible,
            'editable_fields' => $this->editableFields,
        ];
    }
}
