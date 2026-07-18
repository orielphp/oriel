<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * A text column in a Table (ADR-0011, decorations added by ADR-0024 D4).
 * date(), dateTime(), and numeric() are convenience methods that install a
 * formatStateUsing() closure (ADR-0017 D4): the wire still carries only the
 * formatted string, and whichever formatter was called most recently wins,
 * matching Filament's single-slot precedence.
 *
 * Decoration (badge, color, limit, plus the base alignment, wrap, tooltip)
 * is separate from value formatting: a static decoration rides the column
 * definition and the cell stays a scalar; a closure decoration is per record
 * and the cell becomes a structured object (ADR-0024 D2).
 */
final class TextColumn extends Column
{
    protected bool|Closure $badge = false;

    protected string|Closure|null $color = null;

    protected int|Closure|null $limit = null;

    /**
     * The make argument is the data key, following Filament where the make
     * argument names the column's attribute.
     */
    public static function make(string $key): self
    {
        $column = new self($key);
        $column->configure();

        return $column;
    }

    /**
     * Formats the cell as a date. Applied server side at serialization, so the
     * wire carries the formatted string.
     */
    public function date(string $format = 'M j, Y'): static
    {
        return $this->formatStateUsing(static function (mixed $state) use ($format): mixed {
            if ($state === null) {
                return null;
            }

            if (! ($state instanceof DateTimeInterface || is_string($state) || is_int($state) || is_float($state))) {
                return $state;
            }

            return Carbon::parse($state)->format($format);
        });
    }

    /**
     * Formats the cell as a date and time. Applied server side at
     * serialization.
     */
    public function dateTime(string $format = 'M j, Y H:i'): static
    {
        return $this->date($format);
    }

    /**
     * Formats the cell as a number with optional fixed decimals and locale.
     * Applied server side at serialization.
     */
    public function numeric(?int $decimals = null, ?string $locale = null): static
    {
        return $this->formatStateUsing(static function (mixed $state) use ($decimals, $locale): mixed {
            if ($state === null) {
                return null;
            }

            if (! is_numeric($state)) {
                return $state;
            }

            return Number::format((float) $state, $decimals, locale: $locale);
        });
    }

    /**
     * Renders the cell value inside a pill (ADR-0024 D4). A static true is
     * column wide; a closure is per record. Pairs with color() for the pill
     * color.
     */
    public function badge(bool|Closure $condition = true): static
    {
        $this->badge = $condition;

        return $this;
    }

    /**
     * Colors the cell using the shared ADR-0008 vocabulary (primary, danger,
     * gray, success, warning, info). A static string is column wide; a closure
     * is per record, evaluated with `state`, `record`, and `column`.
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    /**
     * Truncates the displayed value to a character count with an ellipsis
     * (ADR-0024 D4). Column wide, applied in the renderer so the full value
     * stays on the wire for the tooltip and honest sorting.
     */
    public function limit(int|Closure $length): static
    {
        $this->limit = $length;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = parent::toArray();

        if (! ($this->badge instanceof Closure) && $this->badge === true) {
            $column['badge'] = true;
        }

        if (! ($this->color instanceof Closure) && $this->color !== null) {
            $column['color'] = $this->color;
        }

        $limit = $this->limit === null ? null : $this->evaluate($this->limit);

        if (is_int($limit) && $limit > 0) {
            $column['limit'] = $limit;
        }

        return $column;
    }

    /**
     * @return array<string, mixed>
     */
    protected function cellDecoration(mixed $value, mixed $record): array
    {
        $decoration = parent::cellDecoration($value, $record);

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
