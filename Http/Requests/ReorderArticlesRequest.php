<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\ReorderArticlesInput;

final class ReorderArticlesRequest extends FormRequest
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
            'article_ids' => ['present', 'array'],
            'article_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function toInput(): ReorderArticlesInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return ReorderArticlesInput::fromValidated($validated);
    }
}
