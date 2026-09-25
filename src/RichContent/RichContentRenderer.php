<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Reader-supplied rich content to HTML safe to render, and the only place in Oriel where stored
 * markup becomes markup on a page.
 *
 * A sibling of `MarkdownRenderer`, not an extension: that class is mostly its CommonMark
 * environment and its first belt is the parser's configuration, while here the state already is
 * HTML. They share a pattern and are checked against each other by test.
 *
 * The strictest trust class in the protocol: the stored state is markup written by a reader and
 * rendered to other readers, with no conversion step between.
 *
 * So rendering is the boundary, not storage. The state is stored verbatim: sanitising on the way
 * in is lossy, corrupts a document that quotes markup, and puts the decision where a migration or
 * import could bypass it. The column is assumed to hold whatever an attacker could post, and every
 * path out goes through this class. v5 takes the same posture in its docs
 * (`packages/forms/docs/10-rich-editor.md`).
 *
 * Two independent belts. The allow-list is `symfony/html-sanitizer` on `allowSafeElements()` (no
 * `script`, `iframe` or `on*` handler), with link schemes narrowed to http, https and mailto and
 * media schemes to http and https, dropping the `data:` URIs Symfony and v5 permit; it stops
 * execution. The class filter (`AlignmentClassSanitizer`) allows `class` so alignment survives
 * without `style`, and filters its value to the four alignment classes; it stops a reader reaching
 * the host page's utility classes.
 *
 * v5 allows `style` on every element and `data:` media URIs, both documented by v5 as accepted
 * risk. Here content is always reader-supplied, so both are narrowed, and there is no
 * author-facing configuration at all: it is the security boundary, so a setter could only turn it
 * off.
 */
final readonly class RichContentRenderer
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $this->sanitizer = new HtmlSanitizer($this->allowList());
    }

    /**
     * The sanitized HTML for reader-supplied rich content. Blank in, blank out, so an empty editor
     * renders as an absent value. Nothing is caught: the sanitizer parses any input, so an
     * exception from it is a bug in Oriel.
     */
    public function render(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        return $this->sanitizer->sanitize($html);
    }

    /**
     * The allow-list, scoped to what the toolbar can produce. Every element it emits is already in
     * Symfony's safe set, tables, `sub`, `sup`, `pre` and `code` included, so the list adds one
     * attribute (`class`, filtered by value) and narrows two scheme sets.
     */
    private function allowList(): HtmlSanitizerConfig
    {
        return (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowMediaSchemes(['http', 'https'])
            // A relative URL carries no scheme, so it cannot be `javascript:`, and Symfony checks
            // it apart from the scheme lists. Both are v5's setting too; without them an internal
            // link and an attachment from the app's own disk silently lose their attribute.
            // `MarkdownRenderer` carries the same pair.
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            // Allowed, then narrowed to four literal tokens by the sanitizer below. Both halves
            // are required: the allowance alone is an open class attribute, and the filter alone
            // never runs.
            ->allowAttribute('class', allowedElements: '*')
            ->withAttributeSanitizer(new AlignmentClassSanitizer)
            // Rendered content is displayed inside the host page, so a link that
            // opens a new tab gets the opener severed for it.
            ->forceAttribute('a', 'rel', 'noopener noreferrer');
    }
}
