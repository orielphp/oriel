<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Markdown\MarkdownRenderer;
use Oriel\Oriel\RichContent\RichContentRenderer;

/**
 * The read side of rich content: where stored markup renders back to other readers, sanitized.
 *
 * v5's name and semantics: v5 puts `html(bool | Closure $condition = true)` on the
 * `CanFormatState` trait of both its Infolists and Tables packages, and the branch it turns on
 * sanitizes the state. It lands once on the concern TextColumn and TextEntry share.
 *
 * The forced divergence: v5 also renders rich content with no author call when a model implements
 * `HasRichContent` and registered the attribute. That seam is the model, which the application
 * owns, so Oriel cannot auto-detect and the builder says it instead.
 *
 * The cell is `{html: ...}`. A cell carrying `html` is markup and one carrying `value` is data and
 * is escaped. The two keys never appear together, so the renderer never has to choose.
 *
 * `mergeTags()`, `textColors()` and `getFileAttachmentUrlUsing()` are v5's model-attribute
 * settings, landed here for the same reason: the builder says what v5 reads off the model.
 */
trait RendersHtmlState
{
    protected bool|Closure $isHtml = false;

    protected bool|Closure $isMarkdown = false;

    /** @var array<array-key, mixed>|Closure|null */
    protected array|Closure|null $mergeTags = null;

    protected ?Closure $getFileAttachmentUrlUsing = null;

    /** @var array<array-key, mixed>|Closure|null */
    protected array|Closure|null $textColors = null;

    /**
     * Renders the value as rich content: the stored markup is sanitized on the server and reaches
     * the wire under `html`. v5's name and `bool | Closure` signature.
     */
    public function html(bool|Closure $condition = true): static
    {
        $this->isHtml = $condition;

        return $this;
    }

    /**
     * Renders the value as markdown, v5's name and `bool | Closure` signature. It is html() with a
     * conversion first: the markdown becomes HTML through {@see MarkdownRenderer}, which escapes
     * raw HTML and drops unsafe links, and that HTML then crosses the same server side sanitizer
     * every html cell does, so nothing the author or a reader typed reaches the wire as markup
     * unsanitized. v5's `commonMarkOptions()` and `commonMarkExtensions()` are not carried.
     */
    public function markdown(bool|Closure $condition = true): static
    {
        $this->isMarkdown = $condition;

        return $this;
    }

    /**
     * The values stored merge tags resolve to, keyed by tag id: text, an `Htmlable` (sanitized with
     * the rest), or a Closure called once, when its tag first appears. The map or any value may take
     * `$record` and `$state`. A reader can place any tag id, so every value here is readable by
     * whoever writes the content and can view it.
     *
     * @param  array<array-key, mixed>|Closure|null  $tags
     */
    public function mergeTags(array|Closure|null $tags): static
    {
        $this->mergeTags = $tags;

        return $this;
    }

    /**
     * The palette stored text colours resolve against, as on the editor: `TextColor` objects keyed
     * by name, or a colour keyed to its label. Without it v5's defaults apply, and a name that is
     * a colour paints as itself.
     *
     * @param  array<array-key, mixed>|Closure|null  $colors
     */
    public function textColors(array|Closure|null $colors): static
    {
        $this->textColors = $colors;

        return $this;
    }

    /**
     * Replaces the URL a stored attachment resolves to, `fn (string $file, Model $record): ?string`,
     * for a disk or a check of your own; a null answer removes the image's `src`.
     */
    public function getFileAttachmentUrlUsing(?Closure $callback): static
    {
        $this->getFileAttachmentUrlUsing = $callback;

        return $this;
    }

    /** Whether this value renders as rich content, v5's name: html() or markdown(). */
    public function isHtml(): bool
    {
        return (bool) $this->evaluate($this->isHtml) || $this->isMarkdown();
    }

    public function isMarkdown(): bool
    {
        return (bool) $this->evaluate($this->isMarkdown);
    }

    /**
     * The sanitized cell, or null for a blank state so the shared placeholder path applies, as
     * CodeEntry and v5 do.
     *
     * The formatter runs first and the sanitizer second, v5's order: `formatStateUsing()` produces
     * the markup, and the sanitizer is the boundary it then crosses. Reversed, it would sanitize a
     * value the author was about to replace.
     *
     * @return array<string, mixed>|null
     */
    protected function htmlCell(mixed $value, mixed $record): ?array
    {
        $formatted = $this->format($value, $record);

        $markup = match (true) {
            is_string($formatted) => $formatted,
            is_int($formatted), is_float($formatted) => (string) $formatted,
            default => '',
        };

        if ($this->isMarkdown()) {
            $markup = (new MarkdownRenderer)->render($markup);
        }

        $injections = $this->displayInjections($value, $record);
        $callback = $this->getFileAttachmentUrlUsing;

        $rendered = (new RichContentRenderer)
            // Lazy: a map that reads relations costs nothing on a row whose content has no tag.
            ->mergeTags($this->mergeTags === null ? [] : fn (): array => $this->mergeTagValues($injections))
            ->getFileAttachmentUrlUsing($callback === null ? null : fn (string $file): mixed => $this->evaluate($callback, [...$injections, 'file' => $file]))
            ->textColors($this->textColors === null ? null : fn (): mixed => $this->evaluate($this->textColors, $injections))
            ->render($markup);

        if ($rendered === '') {
            return null;
        }

        // Only `html`, with no per-record decoration: a tooltip over a document announces the
        // whole document, and a per-record `url` would wrap markup that may contain an anchor,
        // nesting anchors. The construction guard refuses the static half of this (limit, words,
        // badge).
        return ['html' => $rendered];
    }

    /**
     * Each value stays lazy: a Closure is evaluated with this cell's injections only if its tag
     * appears.
     *
     * @param  array<string, mixed>  $injections
     * @return array<array-key, mixed>
     */
    private function mergeTagValues(array $injections): array
    {
        $tags = $this->evaluate($this->mergeTags, $injections) ?? [];

        if (! is_array($tags)) {
            throw new InvalidArgumentException(sprintf('mergeTags() on "%s" must resolve to an array.', $this->stateKey()));
        }

        return array_map(
            fn (mixed $value): mixed => $value instanceof Closure ? fn (): mixed => $this->evaluate($value, $injections) : $value,
            $tags,
        );
    }

    /**
     * Refuses the combinations whose output would be wrong: markup cut at a character or word
     * count is a broken tag, and a badge is a scalar chip with no room for a document. v5 guards
     * neither and produces the broken output.
     */
    protected function guardHtmlCombinations(): void
    {
        // Markdown cannot spell a merge tag, a stored colour or an attachment, so these three need
        // html() itself, not markdown() standing in for it.
        if (! (bool) $this->evaluate($this->isHtml) && ($this->mergeTags !== null || $this->textColors !== null || $this->getFileAttachmentUrlUsing !== null)) {
            throw new InvalidArgumentException(sprintf('mergeTags(), textColors() and getFileAttachmentUrlUsing() on "%s" act on rich content, so they need html().', $this->stateKey()));
        }

        if (! $this->isHtml()) {
            return;
        }

        $conflicts = array_keys(array_filter([
            'limit()' => $this->limit !== null,
            'words()' => $this->words !== null,
            'badge()' => (bool) $this->evaluate($this->badge),
        ]));

        if ($conflicts !== []) {
            throw new InvalidArgumentException(sprintf('html() or markdown() on "%s" cannot be combined with %s: truncating markup at a character or word count cuts a tag in half, and a badge is a scalar chip rather than a document.', $this->stateKey(), implode(' or ', $conflicts)));
        }
    }
}
