<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\SyncDocumentBlueprintInput;

final class SyncDocumentBlueprintRequest extends FormRequest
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
            'blueprint_key' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    public function toInput(): SyncDocumentBlueprintInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return SyncDocumentBlueprintInput::fromValidated($validated);
    }
}
