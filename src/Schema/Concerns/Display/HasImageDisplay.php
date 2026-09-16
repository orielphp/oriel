<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;

/**
 * Rendering a value as an image (ADR-0024 D5, extracted by ADR-0036 E1, stacking
 * added by ADR-0049 D5), shared by ImageColumn and ImageEntry.
 *
 * Alternative text is REQUIRED by design, a deliberate divergence from
 * Filament, which never emits alt: alt defaults to the label so it is never
 * empty and the axe gate is safe out of the box, and alt() overrides it with
 * per record text. The cell is always structured: `{ value, alt }`, where
 * value is the image source.
 *
 * STACKING. A stacked value is a LIST of sources rather than one, so the cell
 * becomes `{ images: [{ value, alt }, ...], overflow?: n }`. The overflow count
 * is computed server side because limit() is applied there: the renderer is not
 * handed sources it must then decline to draw.
 *
 * Three divergences from v5, all recorded in ADR-0049 D5/D7, all verified
 * against v5.7.5:
 *
 * - overlap() and ring() are INERT in v5 unless stacked() is also set (both
 *   readers sit inside an `$isStacked && ...` ternary at ImageColumn.php:502).
 *   Oriel refuses the pairing at construction instead of accepting config that
 *   does nothing.
 * - v5 accepts any integer ring but styles only 1, 2 and 4, so ring(3) emits a
 *   class matching no rule and silently renders the default width. Oriel accepts
 *   only the values it actually draws and names the legal set when refusing.
 * - v5 defaults ring to NOTHING, which leaves overlapping photographs with no
 *   separating edge. Oriel defaults it to 2 when stacked, for the reason
 *   ADR-0034 C1 always rings a colour swatch: v5's own CSS defines ring-white on
 *   the base class precisely to make the overlap legible, it merely never turns
 *   it on.
 */
trait HasImageDisplay
{
    /** The overlaps the renderer has a literal class for, matching v5's own -space-x-1..8. */
    private const OVERLAPS = [1, 2, 3, 4, 5, 6, 7, 8];

    /** The ring widths the renderer has a literal class for. v5's CSS defines exactly these. */
    private const RINGS = [0, 1, 2, 4];

    protected bool|Closure $circular = false;

    protected ?string $size = null;

    protected string|Closure|null $alt = null;

    protected bool|Closure $stacked = false;

    protected ?int $overlap = null;

    protected ?int $ring = null;

    protected ?int $imageLimit = null;

    protected bool|Closure $limitedRemainingText = false;

    /** Renders the image in a circle. Resolved once at serialization. */
    public function circular(bool|Closure $condition = true): static
    {
        $this->circular = $condition;

        return $this;
    }

    /**
     * The image's drawn size, as a CSS LENGTH rather than a token — v5's own
     * shape (`int | string | Closure`, normalised by `getImageWidth()` /
     * `getImageHeight()` at `tables/src/Columns/ImageColumn.php:262,166`, where
     * an int becomes `"{n}px"`), setting width and height together exactly as
     * v5's `imageSize()` does.
     *
     * BREAKING, ELECTED AT THE 2026-09-16 CHECKPOINT (D1b), and the reason is
     * that the shape it replaces was untrue. The setter read a bare `?string`
     * with no vocabulary anywhere, and the renderer honoured exactly three
     * values through an inline ternary — `sm` drew `size-6`, `lg` drew
     * `size-12`, and EVERYTHING ELSE silently drew `size-9`, with no refusal on
     * the server and not even the dev-time warning the display tuners give. So
     * `->size('xs')` and `->size('2xl')` were both accepted and both drew
     * medium. There was no vocabulary to widen, because there was no vocabulary:
     * v5 does not type this on an enum at all.
     *
     * MIGRATION is mechanical and the three legacy tokens have exact
     * replacements, which is why they are refused rather than mapped: `sm` was
     * `size-6`, so `->size(24)`; the unset default was `size-9`, so `->size(36)`
     * where it was relied on; `lg` was `size-12`, so `->size(48)`. A token is
     * refused by name with this sentence's substance in the message, because a
     * silent remap would be the same defect wearing a migration's clothes.
     *
     * The DEFAULT moves to v5's with it: an unset size draws `2.5rem`, or
     * `2rem` when stacked (`ImageColumn.php:498`), against the `size-9` (2.25rem)
     * this drew before.
     */
    public function size(int|string|null $size): static
    {
        $this->size = $size === null ? null : self::imageLength($size);

        return $this;
    }

    /**
     * A CSS length, or a refusal naming what was passed.
     *
     * @throws InvalidArgumentException when the value is neither an int nor a CSS length
     */
    private static function imageLength(int|string $size): string
    {
        if (is_int($size)) {
            return $size.'px';
        }

        if (preg_match('/^\d+(\.\d+)?(px|rem|em|%|vh|vw|ch)$/', $size) === 1) {
            return $size;
        }

        throw new InvalidArgumentException(sprintf(
            'The image size [%s] is not a CSS length. Pass an integer for pixels (size(24)) or a length with a unit (size(\'2.5rem\')). The tokens sm, md and lg were retired on 2026-09-16: they named three sizes out of a vocabulary that did not exist, and every other token was accepted and drawn as medium. Their exact replacements are size(24), size(36) and size(48).',
            $size,
        ));
    }

    /**
     * The alternative text, a static string or a per record closure. When unset
     * it falls back to the label, which is always derived, so the alt is never
     * empty.
     */
    public function alt(string|Closure $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /**
     * Renders a list value as an overlapping stack, matching v5's stacked().
     * Meaningful only for a value that is a list of sources.
     */
    public function stacked(bool|Closure $condition = true): static
    {
        $this->stacked = $condition;

        $this->guardStackingConfiguration();

        return $this;
    }

    /**
     * How far each image sits over its predecessor, in the renderer's overlap
     * steps. Defaults to 2 when stacked, as v5's does.
     */
    public function overlap(int $overlap): static
    {
        if (! in_array($overlap, self::OVERLAPS, true)) {
            throw new InvalidArgumentException(sprintf(
                'The overlap on %s "%s" must be one of %s, got %d. Those are the steps the renderer has a class for; v5 accepts any integer and then draws nothing for the rest.',
                $this->selfInjectionName(),
                $this->stateKey(),
                implode(', ', self::OVERLAPS),
                $overlap,
            ));
        }

        $this->overlap = $overlap;

        $this->guardStackingConfiguration();

        return $this;
    }

    /**
     * The separating ring drawn around each stacked image, in the app's own
     * surface colour. Defaults to 2 when stacked; ring(0) removes it, which is
     * v5's default and remains reachable.
     */
    public function ring(int $ring): static
    {
        if (! in_array($ring, self::RINGS, true)) {
            throw new InvalidArgumentException(sprintf(
                'The ring on %s "%s" must be one of %s, got %d. Those are the widths the renderer has a class for; v5 accepts any integer and silently falls back to its default width for the rest.',
                $this->selfInjectionName(),
                $this->stateKey(),
                implode(', ', self::RINGS),
                $ring,
            ));
        }

        $this->ring = $ring;

        $this->guardStackingConfiguration();

        return $this;
    }

    /**
     * Draws at most this many images, matching v5's limit() and its default of
     * 3. The remainder is counted server side and rides the cell.
     */
    public function limit(int $limit = 3): static
    {
        if ($limit < 1) {
            throw new InvalidArgumentException(sprintf(
                'The image limit on %s "%s" must be at least 1, got %d.',
                $this->selfInjectionName(),
                $this->stateKey(),
                $limit,
            ));
        }

        $this->imageLimit = $limit;

        return $this;
    }

    /** Shows a "+N" counter for the images limit() withheld, matching v5. */
    public function limitedRemainingText(bool|Closure $condition = true): static
    {
        $this->limitedRemainingText = $condition;

        return $this;
    }

    /**
     * The static image configuration on the wire.
     *
     * @return array<string, mixed>
     */
    protected function imageDisplayProps(): array
    {
        $props = [];

        if ((bool) $this->evaluate($this->circular)) {
            $props['circular'] = true;
        }

        if ($this->size !== null) {
            $props['size'] = $this->size;
        }

        if (! $this->isStacked()) {
            return $props;
        }

        $props['stacked'] = true;
        // Defaulted HERE rather than in the renderer so the wire states the
        // geometry it means, and a reader of the envelope can see it.
        $props['overlap'] = $this->overlap ?? 2;
        $props['ring'] = $this->ring ?? 2;

        if ($this->imageLimit !== null) {
            $props['limit'] = $this->imageLimit;

            if ((bool) $this->evaluate($this->limitedRemainingText)) {
                $props['limitedRemainingText'] = true;
            }
        }

        return $props;
    }

    /**
     * The image cell. `{ value, alt }` for a single source; for a stacked list,
     * `{ images: [{ value, alt }, ...], overflow?: n }`, truncated to limit()
     * here so the renderer is never handed sources it must decline to draw.
     */
    protected function serializeImageCell(mixed $value, mixed $record = null): mixed
    {
        if (! $this->isStacked()) {
            return [
                'value' => $this->format($value, $record),
                'alt' => $this->resolveAlt($value, $record),
            ];
        }

        $sources = is_iterable($value) ? [...$value] : [$value];
        $sources = array_values(array_filter($sources, static fn (mixed $source): bool => $source !== null && $source !== ''));

        $overflow = 0;

        if ($this->imageLimit !== null && count($sources) > $this->imageLimit) {
            $overflow = count($sources) - $this->imageLimit;
            $sources = array_slice($sources, 0, $this->imageLimit);
        }

        $cell = [
            'images' => array_map(fn (int $index, mixed $source): array => [
                'value' => $this->format($source, $record),
                // Each image is named from its OWN source, so an alt() closure
                // sees one image at a time rather than the whole list, and it
                // additionally receives `index`. That injection is not decoration:
                // an image SOURCE is often not derivable back to a person (here it
                // is a generated data URI), so without the position there is no
                // way to name the third avatar in a stack, and the alt would fall
                // back to one shared label repeated N times. A stack that
                // announces "Members, Members, Members" passes axe and tells a
                // screen-reader user nothing.
                'alt' => $this->resolveAlt($source, $record, $index),
            ], array_keys($sources), $sources),
        ];

        // The count crosses ONLY when limitedRemainingText() asked for it, which
        // is v5's own gate ($stateOverLimitCount && hasLimitedRemainingText(),
        // ImageColumn.php:492). The wire therefore describes exactly what is
        // drawn: the renderer paints a "+N" whenever it receives one, and never
        // has to consult a second flag to decide whether to believe it.
        if ($overflow > 0 && (bool) $this->evaluate($this->limitedRemainingText)) {
            $cell['overflow'] = $overflow;
        }

        return $cell;
    }

    /** Whether the component renders its value as a stack. */
    protected function isStacked(): bool
    {
        return (bool) $this->evaluate($this->stacked);
    }

    /**
     * overlap() and ring() describe how images sit OVER one another, so neither
     * means anything without stacked(). v5 accepts both and ignores them; Oriel
     * refuses (ADR-0049 D7). The guard fires in either declaration order because
     * every setter that can create the pair calls back into it.
     */
    private function guardStackingConfiguration(): void
    {
        if ($this->isStacked()) {
            return;
        }

        $set = match (true) {
            $this->overlap !== null => 'overlap()',
            $this->ring !== null => 'ring()',
            default => null,
        };

        if ($set !== null) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" sets %s without stacked(); both describe how images overlap, so neither means anything on a single image.',
                $this->selfInjectionName(),
                $this->stateKey(),
                $set,
            ));
        }
    }

    private function resolveAlt(mixed $value, mixed $record, ?int $index = null): string
    {
        if ($this->alt instanceof Closure) {
            $extra = $index === null ? [] : ['index' => $index];
            $alt = $this->stringOrNull($this->evaluate($this->alt, $this->displayInjections($value, $record) + $extra));

            if ($alt !== null && $alt !== '') {
                return $alt;
            }
        } elseif (is_string($this->alt)) {
            return $this->alt;
        }

        // The alt is required by design, so a missing or unusable closure value
        // falls back to the label rather than emitting an empty alt. getLabel()
        // always derives one, so an unlabelled component reads "Avatar url", not
        // the raw `avatar_url` a screen reader would spell out.
        return $this->getLabel();
    }

    /**
     * The image cell: `{ value, alt }`. value is the (formatted) image source
     * and alt is always present and non-empty. Always structured (ADR-0024 D2).
     *
     * Wired through the trait rather than once per surface, for the reason
     * ADR-0036 E1 gives: it was byte identical on ImageColumn and ImageEntry.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeImageCell($value, $record);
    }
}
