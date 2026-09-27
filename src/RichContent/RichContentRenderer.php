<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Closure;
use Dom\Element;
use Dom\HTMLDocument;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Stringable;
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
 * Merge tags and attachment URLs resolve BEFORE both belts, so a resolved value, markup included,
 * reaches the page only through them.
 *
 * v5 allows `style` on every element and `data:` media URIs, both documented by v5 as accepted
 * risk. Here content is always reader-supplied, so both are narrowed, and the belts have no
 * author-facing configuration at all: they are the security boundary, so a setter could only turn
 * them off.
 */
final readonly class RichContentRenderer
{
    private HtmlSanitizer $sanitizer;

    /**
     * @param  array<array-key, mixed>  $mergeTags  see mergeTags()
     * @param  ?Closure  $fileAttachmentUrl  see getFileAttachmentUrlUsing()
     */
    public function __construct(
        private array $mergeTags = [],
        private ?Closure $fileAttachmentUrl = null,
    ) {
        $this->sanitizer = new HtmlSanitizer($this->allowList());
    }

    /**
     * v5's name and values: a string or number renders as text, an `Htmlable` as markup (which the
     * belts then sanitize), and a Closure is called once, when its tag first appears. A tag the
     * content carries and the map does not renders as nothing, as in v5; with no map at all, tags
     * are left alone.
     *
     * @param  array<array-key, mixed>  $tags
     */
    public function mergeTags(array $tags): static
    {
        return clone ($this, ['mergeTags' => $tags]);
    }

    /**
     * Replaces the URL an attachment's verified id resolves to, `fn (string $file): ?string`; a
     * null or empty answer removes the image's `src`. Without it, a private attachment gets a
     * temporary URL from its disk and a public one its disk URL.
     */
    public function getFileAttachmentUrlUsing(?Closure $callback): static
    {
        return clone ($this, ['fileAttachmentUrl' => $callback]);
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

        return $this->sanitizer->sanitize($this->resolve($html, resolvesMergeTags: true));
    }

    /**
     * Only the attachment URLs, unsanitized, for the edit surface: what an editor loads must be
     * what is stored, and the editor's own schema is its belt there.
     */
    public function resolveFileAttachmentUrls(string $html): string
    {
        return $this->resolve($html, resolvesMergeTags: false);
    }

    /** The URL a verified attachment id resolves to without a callback. */
    public static function fileAttachmentUrl(string $disk, string $path, string $visibility): string
    {
        $storage = Storage::disk($disk);

        // v5's expiry, rounded to the hour so a page rendered twice in it carries one URL.
        return $visibility === 'private'
            ? $storage->temporaryUrl($path, now()->addMinutes(30)->endOfHour())
            : $storage->url($path);
    }

    private function resolve(string $html, bool $resolvesMergeTags): string
    {
        // Attribute names, which no character reference can spell, so the check cannot miss what
        // the parser below would find.
        $mergeTags = $resolvesMergeTags && $this->mergeTags !== [] && stripos($html, 'data-type') !== false;
        $attachments = stripos($html, 'data-id') !== false;

        if (! $mergeTags && ! $attachments) {
            return $html;
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><body></body>', LIBXML_NOERROR);
        $body = $document->body;

        if ($body === null) {
            return $html;
        }

        $body->innerHTML = $html;

        if ($mergeTags) {
            $this->resolveMergeTags($document, $body);
        }

        if ($attachments) {
            $this->resolveAttachments($body);
        }

        return $body->innerHTML;
    }

    /**
     * The same selector the editor parses with, so both readings agree on which spans are tags:
     * the attribute name matches in any case, the value exactly. The list is taken before any
     * replacement, so a value carrying a tag is never resolved in turn.
     */
    private function resolveMergeTags(HTMLDocument $document, Element $body): void
    {
        $values = [];

        foreach ($body->querySelectorAll('span[data-type="mergeTag"]') as $span) {
            $id = $span->getAttribute('data-id');

            if ($id === null || $id === '') {
                continue;
            }

            $value = $values[$id] ??= $this->mergeTagValue($id);

            if (! $value instanceof Htmlable) {
                $span->replaceWith($value);

                continue;
            }

            $holder = $document->createElement('div');
            $holder->innerHTML = $value->toHtml();
            $span->replaceWith(...iterator_to_array($holder->childNodes));
        }
    }

    private function mergeTagValue(string $id): string|Htmlable
    {
        if (! array_key_exists($id, $this->mergeTags)) {
            return '';
        }

        $value = $this->mergeTags[$id];
        $value = $value instanceof Closure ? $value() : $value;

        return match (true) {
            $value instanceof Htmlable => $value,
            $value === null => '',
            is_string($value), is_int($value), is_float($value), $value instanceof Stringable => (string) $value,
            default => throw new InvalidArgumentException(sprintf('Merge tag [%s] resolved to %s; a value is a string, a number, an Htmlable or null.', $id, get_debug_type($value))),
        };
    }

    /**
     * An id this application issued gets a fresh URL; anything else keeps the `src` it was stored
     * with, which the media belt then checks as it checks every image.
     */
    private function resolveAttachments(Element $body): void
    {
        foreach ($body->querySelectorAll('img[data-id]') as $image) {
            $attachment = FileAttachmentId::decode((string) $image->getAttribute('data-id'));

            if ($attachment === null) {
                continue;
            }

            $url = $this->fileAttachmentUrl === null
                ? self::fileAttachmentUrl($attachment['disk'], $attachment['path'], $attachment['visibility'])
                : ($this->fileAttachmentUrl)($attachment['path']);

            if (is_string($url) && $url !== '') {
                $image->setAttribute('src', $url);
            } else {
                $image->removeAttribute('src');
            }
        }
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
