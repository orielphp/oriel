<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Reader-supplied rich content to HTML that is safe to render, and the ONLY place
 * in Oriel where stored markup becomes markup on a page (ADR-0057 D5).
 *
 * IT IS A SIBLING OF `MarkdownRenderer`, NOT AN EXTENSION OF IT, and that was a
 * decision rather than an oversight. MarkdownRenderer's CommonMark environment IS
 * most of that class, and its first belt is the PARSER's configuration; here there
 * is no parse step to configure, because the state already is HTML. What the two
 * share is a pattern and an allow-list shape, not an object: generalising one into
 * the other would have left a class whose main collaborator is unused half the
 * time. They are checked against each other by test rather than by inheritance.
 *
 * THE TRUST STATEMENT, and it is the strictest in the protocol so far.
 *
 * ADR-0053's CodeEntry emits markup GENERATED from the record's own state by a
 * highlighter that escapes every token. ADR-0056's MarkdownRenderer emits markup
 * generated from a READER's text, which is hostile input but is inert until it is
 * converted. This one is a third and stricter class again: the stored state IS
 * markup, written by a reader, and rendered back to OTHER readers. There is no
 * conversion step standing between the two, so nothing about the format makes it
 * safe on the way in.
 *
 * WHICH IS WHY STORAGE IS NOT THE BOUNDARY AND RENDERING IS. The state is stored
 * VERBATIM (ADR-0057 D2), exactly as markdown is: sanitising on the way in is
 * lossy and irreversible, it would corrupt a document that legitimately quotes
 * markup, and it would put the security decision in the one place a future
 * migration or import could bypass. So the column is assumed to hold whatever an
 * attacker could post, and every path out of it goes through this class. Filament
 * v5 reaches the same posture and says so in its own docs ("attackers are able to
 * intercept the value of the component and send a different raw HTML string to the
 * backend", `packages/forms/docs/10-rich-editor.md:354`, verified at v5.7.6).
 *
 * TWO INDEPENDENT BELTS:
 *
 *  1. THE ALLOW-LIST. `symfony/html-sanitizer` on `allowSafeElements()` — Symfony's
 *     vetted set, which carries no `script`, no `iframe` and no `on*` handler at
 *     all — narrowed further than its own defaults: link schemes to http, https and
 *     mailto, and media schemes to http and https, which drops the `data:` URIs
 *     Symfony permits by default and v5 leaves permitted. This is the belt that
 *     stops execution.
 *
 *  2. THE CLASS FILTER (`AlignmentClassSanitizer`). `class` is allowed so that
 *     alignment survives without a `style` attribute, and its VALUE is filtered to
 *     the four classes the renderer's stylesheet defines. This is the belt that
 *     stops a reader reaching the host page's own utility classes.
 *
 * WHAT v5 ALLOWS THAT THIS DOES NOT, both of them documented by v5 as accepted
 * risk rather than found by this session:
 *
 *  - `style` on every element (`SupportServiceProvider.php:122`). The sanitizer
 *    does not parse CSS, so `position: fixed` and `background: url(...)` survive
 *    v5's output. v5's own docs carry a danger callout saying so and telling
 *    integrators to narrow the config if their content is reader-supplied. Here it
 *    always is, so it is narrowed by default and there is no setter to widen it.
 *  - `data:` in media schemes, inherited from Symfony's defaults, which v5 never
 *    overrides. `MarkdownRenderer` already dropped it for the same reason.
 *
 * THERE IS NO AUTHOR-FACING CONFIGURATION, for the reason ADR-0056 gave for
 * refusing `commonMarkOptions()`: this configuration IS the security boundary, so
 * the only interesting thing a setter could do is turn it off.
 */
final readonly class RichContentRenderer
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $this->sanitizer = new HtmlSanitizer($this->allowList());
    }

    /**
     * The sanitized HTML for a piece of reader-supplied rich content.
     *
     * Blank in, blank out, so an empty editor renders as an absent value rather
     * than as an empty element. Nothing is caught: the sanitizer does not throw on
     * malformed input, it parses whatever it is given, and an exception from it
     * would be a bug in Oriel rather than a property of the reader's input —
     * MarkdownRenderer's docblock records what swallowing one costs.
     */
    public function render(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        return $this->sanitizer->sanitize($html);
    }

    /**
     * The allow-list, scoped to what the elected toolbar can actually produce.
     *
     * Every element the toolbar emits is already in Symfony's safe set, tables
     * included (`table`, `thead`, `tbody`, `tr`, `th`, `td` with `colspan` and
     * `rowspan`), as are `sub`, `sup`, `pre` and `code`. So the list adds exactly
     * one attribute — `class`, filtered by value — and narrows two scheme sets.
     */
    private function allowList(): HtmlSanitizerConfig
    {
        return (new HtmlSanitizerConfig)
            ->allowSafeElements()
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->allowMediaSchemes(['http', 'https'])
            // A relative URL carries no scheme, so it cannot be `javascript:` and
            // Symfony checks it on a separate path from the scheme lists above.
            // Both are v5's setting too, and without them an internal link and an
            // attachment served from the app's own disk both lose their attribute
            // silently — the quietly-missing-control failure the doctrine says to
            // fix. `MarkdownRenderer` omitted both when ADR-0057 filed that as a
            // defect in ADR-0056's renderer; the ADR-0056 amendment of 2026-08-10
            // closed it, so both renderers now carry the pair and the two belts
            // agree on relative URLs (verified by the 2026-08-17 security audit).
            ->allowRelativeLinks()
            ->allowRelativeMedias()
            // Allowed as an attribute, then narrowed to four literal tokens by the
            // sanitizer below. Both halves are required: the allowance without the
            // filter is an open class attribute, and the filter without the
            // allowance never runs.
            ->allowAttribute('class', allowedElements: '*')
            ->withAttributeSanitizer(new AlignmentClassSanitizer)
            // Rendered content is displayed inside the host page, so a link that
            // opens a new tab gets the opener severed for it.
            ->forceAttribute('a', 'rel', 'noopener noreferrer');
    }
}
