<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\DiscardDraftInput;

final class DiscardDraftRequest extends FormRequest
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
        ];
    }

    public function toInput(): DiscardDraftInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return DiscardDraftInput::fromValidated($validated);
    }
}
