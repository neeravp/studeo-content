<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use InvalidArgumentException;
use Studeo\Content\Data\UploadContentMediaInput;

final class UploadMediaRequest extends FormRequest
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
            'file' => ['required', 'file'],
            'preset' => ['sometimes', 'nullable', 'string', 'max:100'],
            'documentable_type' => ['sometimes', 'nullable', 'string', 'max:100'],
            'documentable_id' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }

    public function toInput(): UploadContentMediaInput
    {
        $file = $this->file('file');

        if (! $file instanceof UploadedFile) {
            throw new InvalidArgumentException('An uploaded media file is required.');
        }

        /** @var array<string, mixed> $validated */
        $validated = $this->validated();
        $validated['source'] = $file;

        return UploadContentMediaInput::fromValidated($validated);
    }
}
