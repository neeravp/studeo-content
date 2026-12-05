<?php

declare(strict_types=1);

use Studeo\Content\Contracts\ContentSanitizer;
use Studeo\Content\Contracts\ContentTextRenderer;
use Studeo\Content\Enums\TextFormat;
use Studeo\Content\Services\DefaultContentTextRenderer;
use Studeo\Content\Services\HtmlAllowlistSanitizer;

it('returns empty string for empty or whitespace HTML and preserves allowed semantic elements', function (): void {
    $sanitizer = new HtmlAllowlistSanitizer;

    expect($sanitizer)->toBeInstanceOf(ContentSanitizer::class)
        ->and($sanitizer->sanitize(''))->toBe('')
        ->and($sanitizer->sanitize("   \n\t  "))->toBe('');

    $rich = <<<'HTML'
        <h1>Heading</h1>
        <h2>Sub</h2>
        <p>Café — 日本語 <strong>bold</strong> <em>italic</em> <mark>accent</mark> <sup>2</sup> <sub>n</sub> <abbr title="HyperText">HTML</abbr></p>
        <blockquote cite="https://example.test/quote"><p>Quote <q cite="/local">inner</q></p></blockquote>
        <pre><code>echo "ok";</code></pre>
        <ol start="3" reversed><li>Third <kbd>Cmd</kbd></li></ol>
        <ul><li><del>old</del> <ins>new</ins> <small>note</small> <u>u</u> <s>s</s> <b>b</b> <i>i</i> <cite>src</cite></li></ul>
        <hr><br>
        HTML;

    $clean = $sanitizer->sanitize($rich);

    expect($clean)
        ->toContain('<h1>Heading</h1>', '<h2>Sub</h2>', 'Café — 日本語')
        ->toContain('<strong>bold</strong>', '<em>italic</em>', '<mark>accent</mark>', '<sup>2</sup>', '<sub>n</sub>')
        ->toContain('<abbr title="HyperText">HTML</abbr>', '<blockquote cite="https://example.test/quote">')
        ->toContain('<q cite="/local">inner</q>', '<pre><code>echo "ok";</code></pre>')
        ->toContain('<ol start="3" reversed', '<hr>', '<br>');
});

it('drops dangerous subtrees, unwraps disallowed benign containers, and strips unsafe attributes and URIs', function (): void {
    $sanitizer = new HtmlAllowlistSanitizer;

    $hostile = implode('', [
        '<!-- hidden comment -->',
        '<div class="evil" id="x" style="color:red" data-track="1" onclick="alert(1)">',
        '<section><font color="red">Kept text</font></section>',
        '<span class="accent" onmouseover="alert(2)">span text</span>',
        '</div>',
        '<script>window.pwned = true;</script>',
        '<style>body { display:none; }</style>',
        '<iframe src="https://evil.test" srcdoc="<script>alert(1)</script>">fallback</iframe>',
        '<object data="evil.swf"><embed src="evil.swf"></object>',
        '<svg onload="alert(1)"><circle></circle></svg>',
        '<math><mi>x</mi></math>',
        '<template><p>hidden</p></template>',
        '<noscript><img src=x onerror=alert(1)></noscript>',
        '<form action="/steal"><input type="text"><button formaction="https://evil.test">Go</button></form>',
    ]);

    $clean = $sanitizer->sanitize($hostile);

    expect($clean)
        ->toContain('Kept text', '<span>span text</span>');
    expect($clean)
        ->not->toContain('<div', '<section', '<font', 'class=', 'id=', 'style=', 'data-track', 'onclick', 'onmouseover', 'onload', 'onerror');
    expect($clean)
        ->not->toContain('<script', 'pwned', '<style', '<iframe', '<object', '<embed', '<svg', '<math', '<template', '<noscript', '<form', '<input', '<button', 'hidden comment');

    $links = implode(' ', [
        '<a href="javascript:alert(1)">js</a>',
        '<a href="JAVASCRIPT:alert(2)">JS</a>',
        '<a href="&#106;avascript:alert(3)">entity</a>',
        '<a href="vbscript:msgbox(1)">vbs</a>',
        '<a href="data:text/html,<script>alert(1)</script>">data</a>',
        '<a href="//evil.test/phish">proto-rel</a>',
        "<a href=\"https://example.test/\x07bad\">ctrl</a>",
        '<blockquote cite="javascript:alert(1)">bad cite</blockquote>',
        '<q cite="data:text/plain,bad">bad q</q>',
        '<ol start="not-a-number"><li>Item</li></ol>',
    ]);

    $cleanLinks = $sanitizer->sanitize($links);

    expect($cleanLinks)
        ->toContain('<a>js</a>', '<a>JS</a>', '<a>entity</a>', '<a>vbs</a>', '<a>data</a>', '<a>proto-rel</a>', '<a>ctrl</a>')
        ->toContain('<blockquote>bad cite</blockquote>', '<q>bad q</q>', '<ol><li>Item</li></ol>');
    expect($cleanLinks)
        ->not->toContain('javascript:', 'vbscript:', 'data:text', '//evil.test');
});

it('enforces safe link schemes, target allowlist, and rel tokens on anchors', function (): void {
    $sanitizer = new HtmlAllowlistSanitizer;

    $html = implode(' ', [
        '<a href="https://example.test/docs" target="_blank" rel="nofollow evil-token" title="Docs">Docs</a>',
        '<a href="http://example.test/http" target="_top" rel="noopener">HTTP</a>',
        '<a href="mailto:team@example.test">Mail</a>',
        '<a href="tel:+15551234">Call</a>',
        '<a href="/about" target="_self">About</a>',
        '<a href="#section-2">Jump</a>',
    ]);

    $clean = $sanitizer->sanitize($html);

    expect($clean)
        ->toContain('href="https://example.test/docs"', 'target="_blank"', 'title="Docs"')
        ->toContain('rel="nofollow noopener noreferrer"')
        ->toContain('href="http://example.test/http"')
        ->toContain('href="mailto:team@example.test"', 'href="tel:+15551234"', 'href="/about"', 'target="_self"', 'href="#section-2"');
    expect($clean)
        ->not->toContain('evil-token', 'target="_top"');
});

it('renders plain, markdown, and html safely through DefaultContentTextRenderer', function (): void {
    $renderer = new DefaultContentTextRenderer(new HtmlAllowlistSanitizer);

    expect($renderer)->toBeInstanceOf(ContentTextRenderer::class)
        ->and($renderer->render('', TextFormat::Plain))->toBe('')
        ->and($renderer->render('', TextFormat::Markdown))->toBe('')
        ->and($renderer->render('', TextFormat::Html))->toBe('');

    $plain = $renderer->render('<script>alert("1" & \'2\')</script>', TextFormat::Plain);
    expect($plain)
        ->toBe('&lt;script&gt;alert(&quot;1&quot; &amp; &#039;2&#039;)&lt;/script&gt;');
    expect($plain)
        ->not->toContain('<script>');

    $markdown = implode("\n\n", [
        '# Title',
        '**Bold** *em* ~~old~~',
        '<script>alert(1)</script>',
        '[bad](javascript:alert(1)) [data](data:text/html,xss) [ext](https://external.example.test/path)',
        '| A | B |'."\n".'| - | - |'."\n".'| 1 | 2 |',
        str_repeat('> ', 30).'Deep quote',
    ]);

    $renderedMarkdown = $renderer->render($markdown, TextFormat::Markdown);

    expect($renderedMarkdown)
        ->toContain('<h1>Title</h1>', '<strong>Bold</strong>', '<em>em</em>', '<del>old</del>', '<table>')
        ->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->toContain('href="https://external.example.test/path"', 'rel="nofollow ugc noopener noreferrer"');
    expect($renderedMarkdown)
        ->not->toContain('<script>', 'href="javascript:', 'href="data:');

    $renderedHtml = $renderer->render('<p onclick="alert(1)">Safe</p><script>bad()</script>', TextFormat::Html);
    expect($renderedHtml)->toBe('<p>Safe</p>');

    $customSanitizer = new class implements ContentSanitizer
    {
        public function sanitize(string $html): string
        {
            return 'delegated:'.$html;
        }
    };

    expect((new DefaultContentTextRenderer($customSanitizer))->render('<p>Body</p>', TextFormat::Html))
        ->toBe('delegated:<p>Body</p>');
});
