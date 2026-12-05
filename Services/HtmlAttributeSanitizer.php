<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Dom\Attr;
use Dom\Element;
use Studeo\Content\Support\SafeUrls;

final class HtmlAttributeSanitizer
{
    /**
     * @var array<string, list<string>>
     */
    private const array ALLOWED_ATTRIBUTES = [
        'a' => ['href', 'title', 'target', 'rel'],
        'abbr' => ['title'],
        'blockquote' => ['cite'],
        'q' => ['cite'],
        'ol' => ['start', 'reversed'],
    ];

    /**
     * @var list<string>
     */
    private const array ALLOWED_TARGETS = ['_self', '_blank'];

    /**
     * @var list<string>
     */
    private const array ALLOWED_REL_TOKENS = ['nofollow', 'noopener', 'noreferrer', 'ugc'];

    public function sanitize(Element $element, string $tag): void
    {
        $allowed = self::ALLOWED_ATTRIBUTES[$tag] ?? [];

        foreach (iterator_to_array($element->attributes) as $attribute) {
            $this->sanitizeAttribute($element, $tag, $attribute, $allowed);
        }

        if ($tag === 'a') {
            $this->enforceBlankTargetRel($element);
        }
    }

    /**
     * @param  list<string>  $allowed
     */
    private function sanitizeAttribute(Element $element, string $tag, Attr $attribute, array $allowed): void
    {
        $name = strtolower($attribute->name);

        if (! in_array($name, $allowed, true)) {
            $element->removeAttribute($attribute->name);

            return;
        }

        $sanitized = $this->sanitizeAttributeValue($tag, $name, trim($attribute->value));

        if ($sanitized === null) {
            $element->removeAttribute($attribute->name);

            return;
        }

        $element->setAttribute($name, $sanitized);
    }

    private function sanitizeAttributeValue(string $tag, string $name, string $value): ?string
    {
        return match ($name) {
            'href', 'cite' => SafeUrls::isSafe($value) ? $value : null,
            'target' => in_array($value, self::ALLOWED_TARGETS, true) ? $value : null,
            'rel' => $this->sanitizeRelValue($value),
            'start' => $this->isNumericStart($tag, $value) ? $value : null,
            'reversed' => $tag === 'ol' ? '' : null,
            default => $value,
        };
    }

    private function sanitizeRelValue(string $value): ?string
    {
        $tokens = $this->filterRelTokens($value);

        return $tokens === [] ? null : implode(' ', $tokens);
    }

    /**
     * @return list<string>
     */
    private function filterRelTokens(string $value): array
    {
        $parts = preg_split('/\s+/', strtolower(trim($value))) ?: [];
        $allowed = array_filter(
            $parts,
            static fn (string $token): bool => in_array($token, self::ALLOWED_REL_TOKENS, true),
        );

        return array_values(array_unique($allowed));
    }

    private function isNumericStart(string $tag, string $value): bool
    {
        return $tag === 'ol' && preg_match('/\A[0-9]+\z/', $value) === 1;
    }

    private function enforceBlankTargetRel(Element $element): void
    {
        if ($element->getAttribute('target') !== '_blank') {
            return;
        }

        $existing = $element->getAttribute('rel') ?? '';
        $merged = array_values(array_unique([
            ...$this->filterRelTokens($existing),
            'noopener',
            'noreferrer',
        ]));

        $element->setAttribute('rel', implode(' ', $merged));
    }
}
