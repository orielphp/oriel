<?php

declare(strict_types=1);

namespace Oriel\Oriel\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use Oriel\Oriel\RichContent\HtmlNesting;
use Oriel\Oriel\RichContent\RichContentRenderer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Markdown to HTML, and the only place in Oriel that converts it.
 *
 * The input is a reader's text (a preview of what someone typed), so it is treated as hostile and
 * no author-reachable configuration makes it otherwise. Two belts, as CommonMark's own docs advise
 * for untrusted input.
 *
 * The parser escapes raw HTML (`html_input` is `escape`) and drops unsafe link protocols
 * (`allow_unsafe_links` is false). Both are non-default in league/commonmark, so a renderer that
 * merely instantiates it is unsafe.
 *
 * symfony/html-sanitizer then runs over the output regardless. It is an allow-list, so anything
 * unlisted cannot survive.
 *
 * The belts are not symmetric, as mutation measured: the sanitizer alone holds the whole hostile
 * matrix, and only it blocks `data:image/*` URLs (which CommonMark permits) and adds
 * `rel="noopener"`. Neither is removable.
 *
 * No author-facing CommonMark options or extensions are exposed: the only interesting use would
 * be turning the safety off.
 */
final readonly class MarkdownRenderer
{
    private MarkdownConverter $converter;

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        [$this->converter, $this->sanitizer] = self::shared();
    }

    /**
     * Built once per process: nothing in the converter or the allow-list depends on a request or a
     * row, and a sanitizer or a converter keeps no state between documents.
     *
     * @return array{MarkdownConverter, HtmlSanitizer}
     */
    private static function shared(): array
    {
        static $shared;

        return $shared ??= self::build();
    }

    /** @return array{MarkdownConverter, HtmlSanitizer} */
    private static function build(): array
    {
        $environment = new Environment([
            // Raw HTML in the source is escaped into text, never parsed as markup.
            'html_input' => 'escape',
            // A link or image whose protocol is javascript:, vbscript:, file: or a
            // non-image data: loses its href/src rather than the whole element.
            'allow_unsafe_links' => false,
            // Unbounded, a reader's deep nesting overflows the converter's recursion and ends the
            // process. Past either bound the rest is text. Values from CommonMark's security docs.
            'max_nesting_level' => 100,
            'max_delimiters_per_line' => 1000,
        ]);

        // Required: a bare Environment has no renderers registered and throws
        // NoMatchingRendererException on the document node.
        $environment->addExtension(new CommonMarkCoreExtension);

        // GitHub-flavoured is what a reader typing into a web form expects, and the dialect
        // Laravel's Str::markdown() uses. It adds no HTML of its own: every node still renders
        // through the escaping above.
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        return [new MarkdownConverter($environment), new HtmlSanitizer(self::allowList())];
    }

    /**
     * The rendered, sanitized HTML for reader-supplied markdown.
     *
     * Nothing is caught: CommonMark parses any input, so a throw here is a configuration bug in
     * Oriel and belongs in the application's error handler. Catching it would return an empty
     * string indistinguishable from the sanitizer doing its job.
     */
    public function render(string $markdown): string
    {
        if (trim($markdown) === '') {
            return '';
        }

        return $this->sanitizer->sanitize(
            HtmlNesting::cut($this->converter->convert($markdown)->getContent()),
        );
    }

    /**
     * The allow-list, scoped to what markdown can produce: Symfony's `allowSafeElements()` (no
     * script, style, iframe, object, embed or event handler attribute), link schemes narrowed to
     * http, https and mailto, and image schemes to http and https, which drops the `data:` images
     * CommonMark permits.
     *
     * Relative URLs are allowed, which widens nothing: a URL carrying a scheme is not relative.
     * The sanitizer's default drops them silently, leaving `[docs](/docs)` as an `<a>` with no
     * `href`.
     */
    private static function allowList(): HtmlSanitizerConfig
    {
        return new HtmlSanitizerConfig()
            ->allowSafeElements()
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            // Rendered markdown is displayed inside the host page, so a link that
            // opens a new tab gets the opener severed for it.
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(RichContentRenderer::MAX_INPUT_LENGTH);
    }
}
