<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\ReorderBlocksInput;
use Studeo\Content\Rules\SlotNameRule;

final class ReorderBlocksRequest extends FormRequest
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
            'slot' => ['sometimes', 'required', 'string', new SlotNameRule],
            'block_ids' => ['present', 'array'],
            'block_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function toInput(): ReorderBlocksInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return ReorderBlocksInput::fromValidated($validated);
    }
}
