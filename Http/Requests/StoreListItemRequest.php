<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\CreateListItemInput;
use Studeo\Content\Rules\SafeUrlRule;

final class StoreListItemRequest extends FormRequest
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
            'parent_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'position' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body' => ['sometimes', 'nullable', 'string'],
            'url' => ['sometimes', 'nullable', 'string', new SafeUrlRule],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function toInput(): CreateListItemInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return CreateListItemInput::fromValidated($validated);
    }
}
