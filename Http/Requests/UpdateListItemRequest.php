<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\UpdateListItemInput;
use Studeo\Content\Rules\SafeUrlRule;

final class UpdateListItemRequest extends FormRequest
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
            'label' => ['sometimes', 'nullable', 'string', 'max:255'],
            'body' => ['sometimes', 'nullable', 'string'],
            'url' => ['sometimes', 'nullable', 'string', new SafeUrlRule],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function toInput(): UpdateListItemInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return UpdateListItemInput::fromValidated($validated);
    }
}
