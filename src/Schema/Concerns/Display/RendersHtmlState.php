<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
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
 */
trait RendersHtmlState
{
    protected bool|Closure $isHtml = false;

    /**
     * Renders the value as rich content: the stored markup is sanitized on the server and reaches
     * the wire under `html`. v5's name and `bool | Closure` signature.
     */
    public function html(bool|Closure $condition = true): static
    {
        $this->isHtml = $condition;

        return $this;
    }

    /** Whether this value renders as rich content, v5's name. */
    public function isHtml(): bool
    {
        return (bool) $this->evaluate($this->isHtml);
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

        $rendered = (new RichContentRenderer)->render($markup);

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
     * Refuses the combinations whose output would be wrong: markup cut at a character or word
     * count is a broken tag, and a badge is a scalar chip with no room for a document. v5 guards
     * neither and produces the broken output.
     */
    protected function guardHtmlCombinations(): void
    {
        if (! $this->isHtml()) {
            return;
        }

        $conflicts = array_keys(array_filter([
            'limit()' => $this->limit !== null,
            'words()' => $this->words !== null,
            'badge()' => (bool) $this->evaluate($this->badge),
        ]));

        if ($conflicts !== []) {
            throw new InvalidArgumentException(sprintf('html() on "%s" cannot be combined with %s: truncating markup at a character or word count cuts a tag in half, and a badge is a scalar chip rather than a document.', $this->stateKey(), implode(' or ', $conflicts)));
        }
    }
}
