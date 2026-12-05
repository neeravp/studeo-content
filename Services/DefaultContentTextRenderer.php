<?php

declare(strict_types=1);

namespace Studeo\Content\Services;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkProcessor;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Node;
use Studeo\Content\Contracts\ContentSanitizer;
use Studeo\Content\Contracts\ContentTextRenderer;
use Studeo\Content\Enums\TextFormat;

final class DefaultContentTextRenderer implements ContentTextRenderer
{
    private const int MAX_NESTING_LEVEL = 20;

    private const string EXTERNAL_LINK_REL = 'nofollow ugc noopener noreferrer';

    private readonly MarkdownConverter $markdownConverter;

    public function __construct(
        private readonly ContentSanitizer $sanitizer,
    ) {
        $this->markdownConverter = $this->buildMarkdownConverter();
    }

    public function render(string $content, TextFormat $format): string
    {
        if ($content === '') {
            return '';
        }

        return match ($format) {
            TextFormat::Plain => htmlspecialchars($content, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            TextFormat::Markdown => trim($this->markdownConverter->convert($content)->getContent()),
            TextFormat::Html => $this->sanitizer->sanitize($content),
        };
    }

    private function buildMarkdownConverter(): MarkdownConverter
    {
        return new MarkdownConverter($this->buildEnvironment([
            new CommonMarkCoreExtension,
            new GithubFlavoredMarkdownExtension,
            new ExternalLinkExtension,
        ]));
    }

    /**
     * @param  list<ExtensionInterface>  $extensions
     */
    private function buildEnvironment(array $extensions): Environment
    {
        $environment = new Environment($this->markdownConfiguration());

        foreach ($extensions as $extension) {
            $environment->addExtension($extension);
        }

        $this->attachExternalLinkHandling($environment);

        return $environment;
    }

    /**
     * @return array<string, mixed>
     */
    private function markdownConfiguration(): array
    {
        return [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => self::MAX_NESTING_LEVEL,
            'external_link' => [
                'internal_hosts' => [],
                'open_in_new_window' => false,
                'nofollow' => ExternalLinkProcessor::APPLY_EXTERNAL,
                'noopener' => ExternalLinkProcessor::APPLY_EXTERNAL,
                'noreferrer' => ExternalLinkProcessor::APPLY_EXTERNAL,
            ],
        ];
    }

    private function attachExternalLinkHandling(Environment $environment): void
    {
        $environment->addEventListener(
            DocumentParsedEvent::class,
            fn (DocumentParsedEvent $event): null => $this->applyExternalLinkRel($event),
            -60,
        );
    }

    private function applyExternalLinkRel(DocumentParsedEvent $event): null
    {
        foreach ($event->getDocument()->iterator() as $node) {
            $this->applyRelIfExternal($node);
        }

        return null;
    }

    private function applyRelIfExternal(Node $node): void
    {
        if (! $this->isExternalLink($node)) {
            return;
        }

        $node->data->set('attributes/rel', self::EXTERNAL_LINK_REL);
    }

    private function isExternalLink(Node $node): bool
    {
        return $node instanceof Link && $node->data->get('external', false) === true;
    }
}
