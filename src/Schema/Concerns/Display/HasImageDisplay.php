<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;

/**
 * Renders a value as an image, shared by ImageColumn and ImageEntry.
 *
 * Alt text is required, a deliberate divergence from v5, which never emits alt: it defaults to the
 * label so it is never empty, and alt() overrides it per record. A single image's cell is `{
 * value, alt }`, value being the source.
 *
 * A stacked value is a list of sources, so the cell becomes `{ images: [{ value, alt }, ...],
 * overflow?: n }`. The overflow is counted server side, where limit() applies, so the renderer is
 * never handed sources it must decline to draw.
 *
 * Three divergences from v5. overlap() and ring() are inert in v5 unless stacked() is set; Oriel
 * refuses the pairing. v5 accepts any ring but styles only 1, 2 and 4, so ring(3) silently draws
 * the default; Oriel accepts only what it draws. v5 defaults ring to nothing, leaving overlapping
 * photographs with no separating edge; Oriel defaults it to 2 when stacked, which v5's own CSS
 * provides for but never turns on.
 */
trait HasImageDisplay
{
    /** The overlaps the renderer has a literal class for, v5's -space-x-1 to 8. */
    private const OVERLAPS = [1, 2, 3, 4, 5, 6, 7, 8];

    /** The ring widths the renderer has a literal class for, the ones v5's CSS defines. */
    private const RINGS = [0, 1, 2, 4];

    protected bool|Closure $circular = false;

    protected ?string $size = null;

    protected string|Closure|null $alt = null;

    protected bool|Closure $stacked = false;

    protected ?int $overlap = null;

    protected ?int $ring = null;

    protected ?int $imageLimit = null;

    protected bool|Closure $limitedRemainingText = false;

    /**
     * v5's `extraImgAttributes()`, on each <img> the cell or entry draws. The RAW bag of ADR-0085,
     * so the names reach the image verbatim, `src` and `alt` included.
     *
     * @param  array<string, mixed>|Closure  $attributes
     */
    public function extraImgAttributes(array|Closure $attributes, bool $merge = false): static
    {
        return $this->pushExtraAttributes('img', $attributes, $merge);
    }

    /** Renders the image in a circle. Resolved once at serialization. */
    public function circular(bool|Closure $condition = true): static
    {
        $this->circular = $condition;

        return $this;
    }

    /**
     * The image's drawn size as a CSS length, v5's shape (`int | string | Closure`, an int
     * becoming `"{n}px"`), setting width and height together as v5's `imageSize()` does. Unset, it
     * draws `2.5rem`, or `2rem` when stacked, v5's defaults.
     *
     * The tokens `sm` and `lg` are refused by name with their exact replacements (`sm` is
     * `->size(24)`, `lg` is `->size(48)`), because a silent remap would hide the change.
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
     * The alternative text, a static string or a per-record closure. Unset, it falls back to the
     * always-derived label, so the alt is never empty.
     */
    public function alt(string|Closure $alt): static
    {
        $this->alt = $alt;

        return $this;
    }

    /**
     * Renders a list value as an overlapping stack, v5's stacked(). Meaningful only for a list of
     * sources.
     */
    public function stacked(bool|Closure $condition = true): static
    {
        $this->stacked = $condition;

        $this->guardStackingConfiguration();

        return $this;
    }

    /**
     * How far each image sits over its predecessor, in the renderer's overlap steps. Defaults to 2
     * when stacked, as in v5.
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
     * The separating ring around each stacked image, in the app's surface colour. Defaults to 2
     * when stacked; ring(0) removes it, which is v5's default.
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
     * Draws at most this many images, v5's limit() and its default of 3. The remainder is counted
     * server side and rides the cell.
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

    /** Shows a "+N" counter for the images limit() withheld, as in v5. */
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

        $this->refuseRecordReadingBag('img', 'image');

        $attributes = $this->resolvedExtraAttributes('img');

        if ($attributes !== []) {
            $props['extraImgAttributes'] = (object) $attributes;
        }

        if (! $this->isStacked()) {
            return $props;
        }

        $props['stacked'] = true;
        // Defaulted here rather than in the renderer so the wire states the geometry it means.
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
     * The image cell. `{ value, alt }` for a single source; for a stacked list `{ images: [{
     * value, alt }, ...], overflow?: n }`, truncated to limit() here.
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
                // Each image is named from its own source, so an alt() closure sees one image at a
                // time and also receives `index`. An image source often cannot be traced back to a
                // person, so without the position a stack would repeat one shared label ("Members,
                // Members, Members"), which passes axe and tells a screen-reader user nothing.
                'alt' => $this->resolveAlt($source, $record, $index),
            ], array_keys($sources), $sources),
        ];

        // The count crosses only when limitedRemainingText() asked for it, v5's own gate, so the
        // wire describes what is drawn and the renderer paints a "+N" whenever it receives one.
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
     * overlap() and ring() describe how images sit over one another, so neither means anything
     * without stacked(). v5 accepts and ignores both; Oriel refuses. The guard fires in either
     * declaration order because every setter that can create the pair calls it.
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

        // A missing or unusable alt falls back to the label rather than an empty alt. getLabel()
        // always derives one, so an unlabelled component reads "Avatar url" rather than the raw
        // `avatar_url` a screen reader would spell out.
        return $this->getLabel();
    }

    /**
     * The image cell: `{ value, alt }`, the formatted source and an always non-empty alt. Wired
     * through the trait so ImageColumn and ImageEntry cannot drift.
     */
    public function serializeCell(mixed $value, mixed $record = null): mixed
    {
        return $this->serializeImageCell($value, $record);
    }
}
