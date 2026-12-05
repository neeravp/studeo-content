<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;
use Studeo\Content\Contracts\ContentSanitizer;

final class HtmlAllowlistSanitizer implements ContentSanitizer
{
    /**
     * @var list<string>
     */
    private const array ALLOWED_TAGS = [
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'p', 'br', 'hr', 'blockquote', 'pre',
        'ul', 'ol', 'li',
        'strong', 'b', 'em', 'i', 'u', 's', 'del', 'ins',
        'small', 'mark', 'sup', 'sub', 'code', 'kbd',
        'abbr', 'cite', 'q', 'span', 'a',
    ];

    /**
     * @var list<string>
     */
    private const array DROPPED_TAGS = [
        'script', 'style', 'iframe', 'object', 'embed',
        'svg', 'math', 'template', 'noscript', 'textarea',
        'title', 'head', 'meta', 'link', 'base',
        'form', 'input', 'button', 'select', 'option',
        'applet', 'frame', 'frameset',
    ];

    public function __construct(
        private readonly HtmlAttributeSanitizer $attributeSanitizer = new HtmlAttributeSanitizer,
    ) {}

    public function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $document = HTMLDocument::createFromString(
            "<!DOCTYPE html><html><head><meta charset=\"UTF-8\"></head><body>{$html}</body></html>",
            LIBXML_NOERROR,
        );
        $body = $document->body;

        if (! $body instanceof Element) {
            return '';
        }

        $this->sanitizeChildren($body);

        return trim($body->innerHTML);
    }

    private function sanitizeChildren(Node $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $child) {
            $this->sanitizeNode($child);
        }
    }

    private function sanitizeNode(Node $node): void
    {
        if ($node instanceof Text) {
            return;
        }

        if (! $node instanceof Element) {
            $node->parentNode?->removeChild($node);

            return;
        }

        $this->sanitizeElement($node);
    }

    private function sanitizeElement(Element $element): void
    {
        $tag = strtolower($element->localName);

        if (in_array($tag, self::DROPPED_TAGS, true)) {
            $element->remove();

            return;
        }

        $this->sanitizeChildren($element);

        if (! in_array($tag, self::ALLOWED_TAGS, true)) {
            $this->unwrapElement($element);

            return;
        }

        $this->attributeSanitizer->sanitize($element, $tag);
    }

    private function unwrapElement(Element $element): void
    {
        $parent = $element->parentNode;

        if ($parent === null) {
            $element->remove();

            return;
        }

        foreach (iterator_to_array($element->childNodes) as $child) {
            $parent->insertBefore($child, $element);
        }

        $element->remove();
    }
}
