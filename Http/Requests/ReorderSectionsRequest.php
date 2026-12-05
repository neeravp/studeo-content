<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\ReorderSectionsInput;

final class ReorderSectionsRequest extends FormRequest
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
            'section_ids' => ['present', 'array'],
            'section_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function toInput(): ReorderSectionsInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return ReorderSectionsInput::fromValidated($validated);
    }
}
