<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Illuminate\Support\Facades\Validator;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Rules\ContentKeyRule;
use Studeo\Content\Rules\ContentTypeKeyRule;
use Studeo\Content\Rules\SafeUrlRule;
use Studeo\Content\Rules\SlotNameRule;

final class ContentInputValidator
{
    public function validateDocumentInput(CreateDocumentInput $input): void
    {
        $this->validateDocumentTarget($input->documentable_type, $input->documentable_id, $input->blueprint_key);
    }

    public function validateDocumentTarget(string $documentableType, string $documentableId, ?string $blueprintKey = null): void
    {
        Validator::make([
            'documentable_type' => $documentableType,
            'documentable_id' => $documentableId,
            'blueprint_key' => $blueprintKey,
        ], [
            'documentable_type' => ['required', 'string', 'max:100'],
            'documentable_id' => ['required', 'string', 'max:64'],
            'blueprint_key' => ['nullable', 'string', 'max:120'],
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function validateSectionFields(array $fields, bool $partial = false): void
    {
        Validator::make($fields, [
            'key' => ['nullable', 'string', new ContentKeyRule],
            'position' => ['nullable', 'integer', 'min:0'],
            'eyebrow' => ['nullable', 'string', 'max:255'],
            'heading' => ['nullable', 'string', 'max:255'],
            'subheading' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:100'],
            'variant' => ['nullable', 'string', 'max:100'],
            'is_visible' => $partial ? ['sometimes', 'required', 'boolean'] : ['boolean'],
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function validateArticleFields(array $fields, bool $partial = false): void
    {
        Validator::make($fields, [
            'key' => ['nullable', 'string', new ContentKeyRule],
            'position' => ['nullable', 'integer', 'min:0'],
            'layout' => $partial ? ['sometimes', 'required', 'string', new ContentTypeKeyRule(100)] : ['required', 'string', new ContentTypeKeyRule(100)],
            'variant' => ['nullable', 'string', 'max:100'],
            'eyebrow' => ['nullable', 'string', 'max:255'],
            'heading' => ['nullable', 'string', 'max:255'],
            'subheading' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:100'],
            'is_visible' => $partial ? ['sometimes', 'required', 'boolean'] : ['boolean'],
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function validateBlockFields(array $fields, bool $partial = false): void
    {
        Validator::make($fields, [
            'type' => $partial ? ['sometimes', 'required', 'string', new ContentTypeKeyRule] : ['required', 'string', new ContentTypeKeyRule],
            'slot' => $partial ? ['sometimes', 'required', 'string', new SlotNameRule] : ['required', 'string', new SlotNameRule],
            'key' => ['nullable', 'string', new ContentKeyRule],
            'position' => ['nullable', 'integer', 'min:0'],
            'is_visible' => $partial ? ['sometimes', 'required', 'boolean'] : ['boolean'],
        ])->validate();
    }

    public function validateSlot(string $slot): void
    {
        Validator::make(
            ['slot' => $slot],
            ['slot' => ['required', 'string', new SlotNameRule]],
        )->validate();
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    public function validateListItemFields(array $fields, bool $partial = false): void
    {
        $parentRule = $partial ? ['sometimes', 'nullable', 'integer', 'min:1'] : ['nullable', 'integer', 'min:1'];

        Validator::make($fields, [
            'parent_id' => $parentRule,
            'position' => ['nullable', 'integer', 'min:0'],
            'label' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'url' => ['nullable', 'string', new SafeUrlRule],
            'icon' => ['nullable', 'string', 'max:100'],
        ])->validate();
    }
}
