<?php

declare(strict_types=1);

namespace Oriel\Oriel\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Markdown to HTML, and the ONLY place in Oriel where that conversion happens
 * (ADR-0056 D2).
 *
 * THE TRUST STATEMENT, and it is a stricter one than ADR-0053's. CodeEntry's
 * `html` prop is markup generated from the RECORD's own state, which an author
 * put there. This one is generated from a READER's state: the markdown a person
 * typed into a form field and asked to preview. Reader-supplied text is hostile
 * input by default, so this class assumes it is and is written so that no
 * configuration an author can reach makes it otherwise.
 *
 * TWO INDEPENDENT BELTS, because CommonMark's own documentation says one is not
 * enough ("For security when parsing untrusted input, it's recommended to
 * configure `html_input` and `allow_unsafe_links`", alongside its advice to pair
 * that with a dedicated sanitizer):
 *
 *  1. THE PARSER never emits author markup. `html_input` is `escape`, so a raw
 *     `<script>` block in the source becomes visible text rather than an element,
 *     and `allow_unsafe_links` is false, so CommonMark drops `href`/`src` whose
 *     protocol matches `javascript:`, `vbscript:`, `file:` or a non-image `data:`.
 *     BOTH OF THOSE ARE NON-DEFAULT. league/commonmark ships `html_input` as
 *     `ALLOW` and `allow_unsafe_links` as `true` (`Environment::.., v2.8`), which
 *     is the CommonMark spec's posture rather than a safe one, so a renderer that
 *     merely instantiates the library is unsafe. Filament v5 leaves both at their
 *     defaults and rests entirely on the sanitizer below.
 *
 *  2. THE SANITIZER runs over the parser's output regardless, through
 *     `symfony/html-sanitizer` — the same library Filament v5 reaches for in its
 *     own `Str::sanitizeHtml()` macro. It is an allow-list, so an element or
 *     attribute nobody listed cannot survive it, and it is what catches anything
 *     the first belt was never asked about.
 *
 * THE TWO BELTS ARE NOT SYMMETRIC, and the ADR-0056 mutation check measured the
 * asymmetry rather than leaving it as an assumption. Turning belt ONE off (both
 * options back to the library's permissive defaults) leaves all 44 tests green:
 * the sanitizer alone holds the entire hostile matrix. Turning belt TWO off
 * fails exactly two, and they name what only it can do — CommonMark deliberately
 * PERMITS `data:image/*` URLs, and nothing in the parser adds `rel="noopener"`.
 *
 * So belt two is the one that stops script execution, and belt one is defence in
 * depth behind it plus the reason the escaping is visible in the parser's own
 * output. Neither is removable: the first draft of this docblock claimed they
 * were interchangeable, and the mutation check disproved it.
 *
 * WHAT IS DELIBERATELY NOT CONFIGURABLE: there is no author-facing switch for
 * either belt. Filament exposes `commonMarkOptions()` and `commonMarkExtensions()`
 * on its editor, and those are not ported, because the only interesting thing an
 * author could do with them here is turn the safety off. That is recorded as a
 * divergence in ADR-0056 rather than left as an accidental omission.
 */
final readonly class MarkdownRenderer
{
    private MarkdownConverter $converter;

    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $environment = new Environment([
            // Raw HTML in the source is escaped into text, never parsed as markup.
            'html_input' => 'escape',
            // A link or image whose protocol is javascript:, vbscript:, file: or a
            // non-image data: loses its href/src rather than the whole element.
            'allow_unsafe_links' => false,
        ]);

        // The core extension is what teaches the environment to render CommonMark
        // at all. A bare Environment has no renderers registered and throws
        // NoMatchingRendererException on the document node, which is a mistake
        // worth naming because it fails in a shape that looks like strictness: the
        // first draft of this class omitted it and every payload, hostile AND
        // benign, came back as an empty string. Only the POSITIVE control in the
        // hostile matrix distinguished "the sanitizer held" from "nothing ran",
        // which is the project's suppression-needs-a-positive-control doctrine
        // catching a live bug rather than restating a principle.
        $environment->addExtension(new CommonMarkCoreExtension);

        // GitHub-flavoured is what a reader typing markdown into a web form
        // expects (tables, strikethrough, task lists, autolinks), and it is what
        // Laravel's own Str::markdown() uses, so the dialect matches the one the
        // surrounding ecosystem renders with. The extension brings no HTML of its
        // own: every node it adds still renders through the escaping above.
        $environment->addExtension(new GithubFlavoredMarkdownExtension);

        $this->converter = new MarkdownConverter($environment);
        $this->sanitizer = new HtmlSanitizer($this->allowList());
    }

    /**
     * The rendered, sanitized HTML for a piece of reader-supplied markdown.
     *
     * NOTHING IS CAUGHT HERE, deliberately. The first draft wrapped the convert
     * call in a `catch (CommonMarkException) { return ''; }`, reasoning that a
     * preview over half-typed text should degrade quietly. What that actually did
     * was swallow a CONFIGURATION error — the missing core extension above — and
     * hand back an empty string that was indistinguishable from a sanitizer doing
     * its job. A renderer that cannot render is a bug in Oriel, not a property of
     * the reader's input, and it belongs in the application's error handler where
     * it is visible. Malformed markdown does not throw in the first place;
     * CommonMark parses anything, which is the whole point of the format.
     */
    public function render(string $markdown): string
    {
        if (trim($markdown) === '') {
            return '';
        }

        return $this->sanitizer->sanitize(
            $this->converter->convert($markdown)->getContent(),
        );
    }

    /**
     * The allow-list, scoped to what markdown can actually produce.
     *
     * It is built from `allowSafeElements()` (Symfony's own vetted set, which
     * excludes `script`, `style`, `iframe`, `object`, `embed` and every event
     * handler attribute) and then narrowed further: link schemes are limited to
     * http, https and mailto, so nothing else can appear in an `href` even if a
     * future parser change let one through, and images are limited to http and
     * https, which drops the `data:` images CommonMark's own unsafe-link check
     * deliberately permits.
     *
     * RELATIVE URLs ARE ALLOWED, and that widens nothing (ADR-0056 amendment,
     * 2026-08-10). A scheme allow-list answers "which protocols may appear", and a
     * relative URL has no protocol to answer with, so the two questions never meet;
     * symfony/html-sanitizer keeps them on separate axes and defaults the relative
     * one OFF. The effect of that default was a SILENT drop: `[docs](/docs)` kept
     * its `<a>` and lost its `href`, rendering as unlinked text with nothing said,
     * which made every in-app link a writer typed quietly inert. Turning it on
     * cannot admit a scheme, because a URL carrying one is not relative.
     */
    private function allowList(): HtmlSanitizerConfig
    {
        return (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowRelativeLinks()
            ->allowMediaSchemes(['http', 'https'])
            ->allowRelativeMedias()
            // Rendered markdown is displayed inside the host page, so a link that
            // opens a new tab gets the opener severed for it.
            ->forceAttribute('a', 'rel', 'noopener noreferrer');
    }
}
