<?php

declare(strict_types=1);

namespace Oriel\Oriel\RichContent;

use Closure;
use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Stringable;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Throwable;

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
 * Three independent belts. The allow-list is `symfony/html-sanitizer` on `allowSafeElements()` (no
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
    /** Symfony's own default and v5's, set explicitly so the resolution pass can share it. */
    private const int MAX_INPUT_LENGTH = 20_000;

    /** Above this, the edit surface keeps stored URLs: the parse is quadratic in nesting depth. */
    private const int EDIT_SURFACE_LIMIT = 100_000;

    private HtmlSanitizer $sanitizer;

    /**
     * @param  array<array-key, mixed>|Closure  $mergeTags  see mergeTags()
     * @param  ?Closure  $fileAttachmentUrl  see getFileAttachmentUrlUsing()
     * @param  array<array-key, mixed>|Closure|null  $textColors  see textColors()
     */
    public function __construct(
        private array|Closure $mergeTags = [],
        private ?Closure $fileAttachmentUrl = null,
        private array|Closure|null $textColors = null,
    ) {
        $this->sanitizer = new HtmlSanitizer($this->allowList());
    }

    /**
     * v5's name and values: a string or number renders as text, an `Htmlable` as markup (which the
     * belts then sanitize), and a Closure is called once, when its tag first appears. A tag the
     * content carries and the map does not renders as nothing, as in v5; with no map at all, tags
     * are left alone. A Closure map is evaluated only when the content carries a tag.
     *
     * @param  array<array-key, mixed>|Closure  $tags
     */
    public function mergeTags(array|Closure $tags): static
    {
        return clone ($this, ['mergeTags' => $tags]);
    }

    /**
     * v5's name and forms: a palette keyed by the name the editor stores, whose values are
     * `TextColor` objects, or a colour keyed to its label. A colour span's stored name resolves
     * against it, and with no palette against v5's defaults, so a palette change restyles old
     * content. A name the palette lacks is read as a colour of its own, as v5 does, and one that
     * is neither paints nothing. A Closure is evaluated only when the content carries a colour.
     *
     * @param  array<array-key, mixed>|Closure|null  $colors
     */
    public function textColors(array|Closure|null $colors): static
    {
        return clone ($this, ['textColors' => $colors]);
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

        // Cut at a character boundary twice: before resolving, so the parse is bounded as the
        // sanitizer's is, and after, so the sanitizer's byte cut never splits a character, which
        // blanks the whole document.
        $resolved = $this->resolve(mb_strcut($html, 0, self::MAX_INPUT_LENGTH, 'UTF-8'), display: true);

        return $this->sanitizer->sanitize(mb_strcut($resolved, 0, self::MAX_INPUT_LENGTH, 'UTF-8'));
    }

    /**
     * The content as plain text, v5's `toText()`: merge tags resolved and flattened to text, and
     * read from what the belts left, so no hostile markup reaches a mail's text part either.
     */
    public function toText(string $html): string
    {
        return PlainTextExtractor::extract($this->render($html));
    }

    /**
     * Only the attachment URLs, unsanitized, for the edit surface: what an editor loads must be
     * what is stored, and the editor's own schema is its belt there.
     */
    public function resolveFileAttachmentUrls(string $html): string
    {
        return strlen($html) > self::EDIT_SURFACE_LIMIT ? $html : $this->resolve($html, display: false);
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

    private function resolve(string $html, bool $display): string
    {
        // Attribute names, which no character reference can spell, so the check cannot miss what
        // the parser below would find.
        $mergeTags = $display && $this->mergeTags !== [] && stripos($html, 'data-type') !== false;
        $attachments = stripos($html, 'data-id') !== false;
        // `style` too: a reader's own style on a colour span is removed by the pass, never merely
        // filtered, and that needs the pass to run when a span carries one without a name.
        $colors = $display && (stripos($html, 'data-color') !== false || stripos($html, 'style') !== false);

        if (! $mergeTags && ! $attachments && ! $colors) {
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

        // Also after a merge tag or an attachment resolved, whose value may carry a colour span of
        // its own; the DOM is parsed by then, so looking costs one selector.
        if ($display) {
            $this->resolveTextColors($body);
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
        $spans = $body->querySelectorAll('span[data-type="mergeTag"]');

        if ($spans->length === 0) {
            return;
        }

        $map = $this->mergeTags instanceof Closure ? ($this->mergeTags)() : $this->mergeTags;

        if (! is_array($map)) {
            throw new InvalidArgumentException(sprintf('A merge tag map must resolve to an array, not %s.', get_debug_type($map)));
        }

        if ($map === []) {
            return;
        }

        /** @var array<string, array{string|Element, int}> $values text, or a parsed holder whose children are cloned per tag, with the bytes it adds */
        $values = [];
        $budget = self::MAX_INPUT_LENGTH;

        foreach ($spans as $span) {
            $id = $span->getAttribute('data-id');

            // A tag inside a tag already replaced is gone, so its value is never asked for.
            if ($id === null || $id === '' || ! $span->isConnected) {
                continue;
            }

            // What follows a value that already fills the cut is dropped by the cut, so copying
            // the value once more per tag would only spend memory.
            if ($budget <= 0) {
                $span->remove();

                continue;
            }

            if (! array_key_exists($id, $values)) {
                $value = self::mergeTagValue($id, $map);
                if ($value instanceof Htmlable) {
                    $markup = $value->toHtml();
                    $size = strlen($markup);
                    $holder = $document->createElement('div');
                    $holder->innerHTML = $markup;
                    $value = $holder;
                } else {
                    $size = strlen($value);
                }

                $values[$id] = [$value, $size];
            }

            [$value, $size] = $values[$id];
            $budget -= $size;

            $span->replaceWith(...(is_string($value) ? [$value] : array_map(
                fn (Node $child): Node => $child->cloneNode(true),
                iterator_to_array($value->childNodes),
            )));
        }
    }

    /**
     * Writes each colour span's style from its stored name, whatever style it arrived with: the
     * reader's is removed first, so the belt that follows only sees what was generated here. (A
     * style on any other span is the belt's to keep or drop; it holds the same exact shape.) The
     * same selector the editor parses with, and a name is read exactly as the editor reads it, so a
     * padded one paints nothing on either side. Only the display door runs this; the edit surface
     * paints from its own palette.
     *
     * A span gains about eighty bytes of style, and the document is cut at the sanitizer's limit
     * after this, so the pass spends only the room the cut leaves: past it a span stays unstyled,
     * where the alternative was losing the end of the document.
     */
    private function resolveTextColors(Element $body): void
    {
        $spans = $body->querySelectorAll('span.oriel-color, span.color');

        if ($spans->length === 0) {
            return;
        }

        $palette = $this->textColors === null
            ? TextColor::getDefaults()
            : TextColor::normalize($this->textColorPalette(), 'RichContentRenderer');

        $room = self::MAX_INPUT_LENGTH - strlen($body->innerHTML);

        foreach ($spans as $span) {
            $old = $span->getAttribute('style');
            $span->removeAttribute('style');
            $room += $old === null ? 0 : strlen($old) + 9;

            $name = $span->getAttribute('data-color');

            if ($name === null || ! TextColor::isStorableName($name)) {
                continue;
            }

            $light = ($palette[$name] ?? null)?->getColor() ?? CssColor::sanitize($name);

            if ($light === null) {
                continue;
            }

            $style = sprintf('--color: %s; --dark-color: %s', $light, ($palette[$name] ?? null)?->getDarkColor() ?? $light);
            $cost = strlen($style) + 9;

            if ($cost > $room) {
                continue;
            }

            $room -= $cost;
            $span->setAttribute('style', $style);
        }
    }

    /** @return array<array-key, mixed> */
    private function textColorPalette(): array
    {
        $colors = $this->textColors instanceof Closure ? ($this->textColors)() : $this->textColors;

        return is_array($colors) ? $colors : TextColor::getDefaults();
    }

    /**
     * A value it cannot render is reported and renders as nothing: a reader places tags, so a
     * throw here would let any writer break the page for every viewer.
     *
     * @param  array<array-key, mixed>  $map
     */
    private static function mergeTagValue(string $id, array $map): string|Htmlable
    {
        if (! array_key_exists($id, $map)) {
            return '';
        }

        try {
            $value = $map[$id] instanceof Closure ? $map[$id]() : $map[$id];
        } catch (Throwable $exception) {
            report($exception);

            return '';
        }

        if ($value instanceof Htmlable) {
            return $value;
        }

        if ($value === null || is_scalar($value) || $value instanceof Stringable) {
            // The HTML parser would end a text node at a NUL; the replacement character keeps the rest.
            return str_replace("\0", "\u{FFFD}", (string) $value);
        }

        report(new InvalidArgumentException(sprintf('Merge tag [%s] resolved to %s; a value is a string, a number, an Htmlable or null.', $id, get_debug_type($value))));

        return '';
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

            try {
                $url = $this->fileAttachmentUrl === null
                    ? self::fileAttachmentUrl($attachment['disk'], $attachment['path'], $attachment['visibility'])
                    : ($this->fileAttachmentUrl)($attachment['path']);
            } catch (InvalidArgumentException|RuntimeException $exception) {
                // A disk gone from the config, or one that cannot sign: the page stays up with the
                // stored URL, and the failure goes to the log rather than to every viewer.
                report($exception);

                continue;
            }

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
            ->withMaxInputLength(self::MAX_INPUT_LENGTH)
            ->allowSafeElements()
            // Symfony's safe set allows both; the toolbar writes neither, and a browser prefers
            // `srcset` to the `src` the media schemes check and a private attachment re-signs.
            ->dropAttribute('srcset', '*')
            ->dropElement('source')
            // Elements the toolbar cannot produce that change how the REST of a document parses or
            // moves: `plaintext` never closes, so a mail or a server-rendered page loses everything
            // after it, `xmp`, `listing` and `template` switch the parser's mode or hide their
            // content, and `marquee` moves text no reader asked to move.
            ->dropElement('plaintext')
            ->dropElement('xmp')
            ->dropElement('listing')
            ->dropElement('template')
            ->dropElement('marquee')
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
            // The tail tools' attributes, each on the one element the editor writes it to and
            // filtered to its shape (ContentAttributeSanitizer). `width`, `height` and `alt`
            // are already Symfony's; the sanitizer narrows the image's.
            ->allowAttribute('style', allowedElements: ['span'])
            ->allowAttribute('data-color', allowedElements: ['span'])
            ->allowAttribute('data-cols', allowedElements: ['div'])
            ->allowAttribute('data-col-span', allowedElements: ['div'])
            ->allowAttribute('data-from-breakpoint', allowedElements: ['div'])
            ->allowAttribute('data-type', allowedElements: ['div'])
            ->withAttributeSanitizer(new ContentAttributeSanitizer)
            // Rendered content is displayed inside the host page, so a link that
            // opens a new tab gets the opener severed for it.
            ->forceAttribute('a', 'rel', 'noopener noreferrer');
    }
}
