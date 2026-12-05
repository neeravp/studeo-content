<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\StampRepeatableArticleInput;
use Studeo\Content\Rules\ContentKeyRule;

final class StampRepeatableArticleRequest extends FormRequest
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
            'eyebrow' => ['sometimes', 'nullable', 'string', 'max:255'],
            'heading' => ['sometimes', 'nullable', 'string', 'max:255'],
            'subheading' => ['sometimes', 'nullable', 'string'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'variant' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_visible' => ['sometimes', 'boolean'],
            'blueprint_key' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    public function toInput(): StampRepeatableArticleInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return StampRepeatableArticleInput::fromValidated($validated);
    }
}
