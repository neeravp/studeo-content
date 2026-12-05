<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\CreateBlockInput;
use Studeo\Content\Rules\ContentKeyRule;
use Studeo\Content\Rules\ContentTypeKeyRule;
use Studeo\Content\Rules\FocalCoordinateRule;
use Studeo\Content\Rules\SafeUrlRule;
use Studeo\Content\Rules\SlotNameRule;

final class StoreBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'string', new ContentTypeKeyRule],
            'slot' => ['sometimes', 'required', 'string', new SlotNameRule],
            'key' => ['sometimes', 'nullable', 'string', new ContentKeyRule],
            'position' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'is_visible' => ['sometimes', 'boolean'],
            'payload' => ['sometimes', 'array'],
            'payload.focal_x' => ['sometimes', 'nullable', new FocalCoordinateRule],
            'payload.focal_y' => ['sometimes', 'nullable', new FocalCoordinateRule],
            'payload.link_url' => ['sometimes', 'nullable', 'string', new SafeUrlRule],
        ];
    }

    public function toInput(): CreateBlockInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        if ($this->hasPayloadArray()) {
            $validated['payload'] = $this->input('payload');
        }

        return CreateBlockInput::fromValidated($validated);
    }

    private function hasPayloadArray(): bool
    {
        return $this->exists('payload') && is_array($this->input('payload'));
    }
}
