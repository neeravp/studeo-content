<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class DocumentTargetRequest extends FormRequest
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
            'include_hidden' => ['sometimes', 'boolean'],
        ];
    }

    public function documentableType(): string
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return trim((string) ($validated['documentable_type'] ?? ''));
    }

    public function documentableId(): string
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return trim((string) ($validated['documentable_id'] ?? ''));
    }

    public function includeHidden(bool $default = true): bool
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        if (! array_key_exists('include_hidden', $validated)) {
            return $default;
        }

        return filter_var($validated['include_hidden'], FILTER_VALIDATE_BOOLEAN);
    }
}
