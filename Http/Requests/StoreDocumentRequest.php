<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Studeo\Content\Data\CreateDocumentInput;
use Studeo\Content\Enums\DocumentState;

final class StoreDocumentRequest extends FormRequest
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
            'state' => ['sometimes', 'string', new Enum(DocumentState::class)],
            'blueprint_key' => ['sometimes', 'nullable', 'string', 'max:120'],
            'published_at' => ['sometimes', 'nullable', 'date'],
        ];
    }

    public function toInput(): CreateDocumentInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return CreateDocumentInput::fromValidated($validated);
    }
}
