<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\StartDraftInput;

final class StartDraftRequest extends FormRequest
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
            'documentable_type' => ['required', 'string', 'max:100'],
            'documentable_id' => ['required', 'string', 'max:64'],
            'blueprint_key' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    public function toInput(): StartDraftInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return StartDraftInput::fromValidated($validated);
    }
}
