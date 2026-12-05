<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\CreateArticleInput;
use Studeo\Content\Rules\ContentKeyRule;
use Studeo\Content\Rules\ContentTypeKeyRule;

final class StoreArticleRequest extends FormRequest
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
            'key' => ['sometimes', 'nullable', 'string', new ContentKeyRule],
            'position' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'layout' => ['sometimes', 'required', 'string', new ContentTypeKeyRule(100)],
            'variant' => ['sometimes', 'nullable', 'string', 'max:100'],
            'eyebrow' => ['sometimes', 'nullable', 'string', 'max:255'],
            'heading' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subheading' => ['sometimes', 'nullable', 'string'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_visible' => ['sometimes', 'boolean'],
        ];
    }

    public function toInput(): CreateArticleInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return CreateArticleInput::fromValidated($validated);
    }
}
