<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Concerns\Display;

use Closure;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Enums\FontWeight;
use Oriel\Oriel\Schema\Enums\TextSize;
use Oriel\Oriel\Support\Contracts\HasColor;

/**
 * How a displayed value is emphasised: as a pill, in a colour, at a weight, at a size, shared by
 * TextColumn and TextEntry. A static value rides the component definition and leaves the cell a
 * scalar; a closure is per record and rides the resolved cell. weight() and size() are
 * static-only, having no per-record use yet; widening later is additive.
 */
trait StylesDisplayText
{
    use ResolvesDisplayClosures;

    protected bool|Closure $badge = false;

    protected string|Closure|null $color = null;

    protected ?FontWeight $weight = null;

    protected ?TextSize $textSize = null;

    /**
     * Renders the value inside a pill. A static true is component-wide; a closure is per record.
     * Pairs with color().
     */
    public function badge(bool|Closure $condition = true): static
    {
        $this->badge = $condition;

        return $this;
    }

    /**
     * Colours the value from the shared vocabulary (primary, danger, gray, success, warning,
     * info). A static string is component-wide; a closure is per record, evaluated with `state`,
     * `record` and the component.
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    /** Accepts the enum or its string value. */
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
     * Accepts the enum or its string value, and `base` as an alias for the medium case, as in v5.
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

        // An unset colour, or a closure answering null, falls back to the case's, as in v5.
        if ($this->color === null || $this->color instanceof Closure) {
            $color = $this->color instanceof Closure ? $this->stringOrNull($this->evaluateForRecord($this->color, $value, $record)) : null;
            $color ??= $value instanceof HasColor ? $value->getColor() : null;

            if ($color !== null) {
                $decoration['color'] = $color;
            }
        }

        return $decoration;
    }
}
