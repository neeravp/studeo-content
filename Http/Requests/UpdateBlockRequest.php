<?php

declare(strict_types=1);

namespace Studeo\Content\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Studeo\Content\Data\UpdateBlockInput;
use Studeo\Content\Rules\ContentKeyRule;
use Studeo\Content\Rules\FocalCoordinateRule;
use Studeo\Content\Rules\SafeUrlRule;

final class UpdateBlockRequest extends FormRequest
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
            'key' => ['sometimes', 'nullable', 'string', new ContentKeyRule],
            'is_visible' => ['sometimes', 'required', 'boolean'],
            'payload' => ['sometimes', 'array'],
            'payload.focal_x' => ['sometimes', 'nullable', new FocalCoordinateRule],
            'payload.focal_y' => ['sometimes', 'nullable', new FocalCoordinateRule],
            'payload.link_url' => ['sometimes', 'nullable', 'string', new SafeUrlRule],
        ];
    }

    public function toInput(): UpdateBlockInput
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        if ($this->hasPayloadArray()) {
            $validated['payload'] = $this->input('payload');
        }

        return UpdateBlockInput::fromValidated($validated);
    }

    private function hasPayloadArray(): bool
    {
        return $this->exists('payload') && is_array($this->input('payload'));
    }
}
