<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\ReorderListItemsInput;

final class ReorderListItemsRequest extends FormRequest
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
            'item_ids' => ['present', 'array'],
            'item_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function toInput(): ReorderListItemsInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return ReorderListItemsInput::fromValidated($validated);
    }
}
