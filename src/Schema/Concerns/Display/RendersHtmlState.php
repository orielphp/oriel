<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\RichContent\RichContentRenderer;

/**
 * The READ side of rich content (ADR-0057 D5): where stored markup renders back to
 * other readers, sanitized.
 *
 * IT IS FILAMENT'S NAME AND FILAMENT'S SEMANTICS. v5 puts a public
 * `html(bool | Closure $condition = true)` on the `CanFormatState` trait of BOTH
 * its Infolists and its Tables packages (line 356 of each, verified at v5.7.6),
 * and the branch it turns on runs `Str::sanitizeHtml($state)`. This is the same
 * method doing the same thing, landed once on the concern TextColumn and TextEntry
 * already share so the two surfaces cannot fork.
 *
 * WHERE IT DIVERGES FROM v5, and the divergence is forced rather than chosen. v5
 * ALSO renders rich content with no author call at all: when a model implements
 * `HasRichContent` and has registered the attribute, `getConstantStateFromRecord()`
 * hands the column a `RichContentAttribute` and `formatState()` detects it
 * (`HasState.php:1092-1099`). That seam is the MODEL, and Oriel does not own
 * models — the application does. So Oriel cannot auto-detect and does not pretend
 * to: the builder says it. That is the rule-10 line, recorded rather than papered
 * over.
 *
 * THE CELL IS `{html: ...}`, WHICH IS THE ADR-0053 BOUNDING PATTERN. `html` was
 * already the protocol's one markup key, written by CodeEntry alone; this is the
 * second writer and the last one this ADR adds. A cell carrying `html` is markup
 * and the renderer treats it as such; a cell carrying `value` is data and is
 * escaped. The two keys are never both present, so the renderer never has to
 * choose.
 */
trait RendersHtmlState
{
    protected bool|Closure $isHtml = false;

    /**
     * Renders the value as rich content rather than as text: the stored markup is
     * sanitized on the server and reaches the wire under the `html` key.
     *
     * Filament's name and Filament's `bool | Closure` signature.
     */
    public function html(bool|Closure $condition = true): static
    {
        $this->isHtml = $condition;

        return $this;
    }

    /** Whether this value renders as rich content. Filament's name. */
    public function isHtml(): bool
    {
        return (bool) $this->evaluate($this->isHtml);
    }

    /**
     * The sanitized cell, or null for a blank state so the shared placeholder path
     * applies — which is what CodeEntry does and what v5 does.
     *
     * The formatter runs FIRST and the sanitizer second, which is v5's order too:
     * `formatStateUsing()` is the author's slot and produces the markup, and the
     * sanitizer is the boundary that markup then crosses. Reversing them would
     * sanitize a value the author was about to replace.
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

        // ONLY `html`, with no per-record decoration merged onto it. Decoration
        // assumes a scalar: a tooltip over a document announces the whole
        // document, and a per-record `url` would wrap markup that may itself
        // contain an anchor, producing the nested anchors ADR-0033 already ruled
        // out. The construction guard refuses the static half of the same
        // problem (limit, words, badge); this is the per-record half.
        return ['html' => $rendered];
    }

    /**
     * Refuses the combinations whose output would be wrong rather than merely odd.
     *
     * Truncation cuts a string at a character or word count, and a string of markup
     * cut at an arbitrary offset is a broken tag; a badge is a scalar chip with no
     * room for a document. v5 guards neither and simply produces the broken
     * output — the doctrine says to fix that rather than mirror it, and a
     * construction guard is where every other Oriel invariant of this shape lives.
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
