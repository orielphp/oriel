<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\TextSize;

/**
 * How a displayed value is EMPHASISED: as a pill, in a colour, at a weight, at a
 * size (ADR-0024 D4 for badge/color, widened by ADR-0049), shared by TextColumn
 * and TextEntry.
 *
 * The static/closure split is ADR-0024 D2's throughout: a static value rides the
 * component definition and leaves the cell a scalar; a closure is per record and
 * rides the resolved cell instead. weight() and size() are static-only, matching
 * how v5 evaluates them per state but with no per-record use Oriel has found and
 * no wish to grow a cell key speculatively; a per-record weight can be reached
 * today through badge()/color(), and widening later stays additive.
 */
trait StylesDisplayText
{
    use ResolvesDisplayClosures;

    protected bool|Closure $badge = false;

    protected string|Closure|null $color = null;

    protected ?FontWeight $weight = null;

    protected ?TextSize $textSize = null;

    /**
     * Renders the value inside a pill (ADR-0024 D4). A static true is component
     * wide; a closure is per record. Pairs with color() for the pill colour.
     */
    public function badge(bool|Closure $condition = true): static
    {
        $this->badge = $condition;

        return $this;
    }

    /**
     * Colours the value using the shared ADR-0008 vocabulary (primary, danger,
     * gray, success, warning, info). A static string is component wide; a closure
     * is per record, evaluated with `state`, `record`, and the component.
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    /**
     * Sets the font weight, matching Filament v5's weight(). Accepts the enum or
     * its string value.
     */
    public function weight(FontWeight|string|null $weight): static
    {
        if (is_string($weight)) {
            $weight = FontWeight::tryFrom($weight) ?? throw new InvalidArgumentException(sprintf(
                'The weight must be one of %s, got "%s".',
                implode(', ', array_map(static fn (FontWeight $case): string => $case->value, FontWeight::cases())),
                $weight,
            ));
        }

        $this->weight = $weight;

        return $this;
    }

    /**
     * Sets the type size, matching Filament v5's size(). Accepts the enum or its
     * string value; v5's own `base` alias for the medium case is accepted too,
     * because that is the word an author reaches for.
     */
    public function size(TextSize|string|null $size): static
    {
        if ($size === 'base') {
            $size = TextSize::Medium;
        }

        if (is_string($size)) {
            $size = TextSize::tryFrom($size) ?? throw new InvalidArgumentException(sprintf(
                'The size must be one of %s, got "%s".',
                implode(', ', array_map(static fn (TextSize $case): string => $case->value, TextSize::cases())),
                $size,
            ));
        }

        $this->textSize = $size;

        return $this;
    }

    /**
     * The static emphasis keys in canonical form, each omitted at its default.
     *
     * @return array<string, mixed>
     */
    protected function textStyleProps(): array
    {
        $props = [];

        if (! ($this->badge instanceof Closure) && $this->badge === true) {
            $props['badge'] = true;
        }

        if (! ($this->color instanceof Closure) && $this->color !== null) {
            $props['color'] = $this->color;
        }

        if ($this->weight !== null) {
            $props['weight'] = $this->weight->value;
        }

        if ($this->textSize !== null) {
            $props['size'] = $this->textSize->value;
        }

        return $props;
    }

    /**
     * The per-record emphasis, evaluated from the RAW state.
     *
     * @return array<string, mixed>
     */
    protected function textStyleCellDecoration(mixed $value, mixed $record): array
    {
        $decoration = [];

        if ($this->badge instanceof Closure && (bool) $this->evaluateForRecord($this->badge, $value, $record)) {
            $decoration['badge'] = true;
        }

        if ($this->color instanceof Closure) {
            $color = $this->stringOrNull($this->evaluateForRecord($this->color, $value, $record));

            if ($color !== null) {
                $decoration['color'] = $color;
            }
        }

        return $decoration;
    }
}
