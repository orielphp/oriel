<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Entries;

use Closure;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * A text entry (ADR-0036 E3), the infolist sibling of TextColumn. Every
 * formatter and decoration below is the SHARED implementation both types use,
 * not a second copy: date()/dateTime()/numeric() install the one
 * formatStateUsing slot (ADR-0017 D4, last call wins), and badge/color rides
 * the ADR-0024 D2 scalar-default rule.
 *
 * Array display is the full v5 surface. listWithLineBreaks() and bulleted()
 * are pure serialization; limitList() and expandableLimitedList() carry
 * client-side expand state, which makes them the one interaction inside an
 * otherwise read-only family.
 */
final class TextEntry extends Entry
{
    protected bool|Closure $badge = false;

    protected string|Closure|null $color = null;

    protected int|Closure|null $limit = null;

    protected bool|Closure $listWithLineBreaks = false;

    protected bool|Closure $bulleted = false;

    protected int|Closure|null $limitList = null;

    protected bool|Closure $expandableLimitedList = false;

    protected function type(): string
    {
        return 'text-entry';
    }

    /** Formats the value as a date, server side, so the wire carries the string. */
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

    public function dateTime(string $format = 'M j, Y H:i'): static
    {
        return $this->date($format);
    }

    /** Formats the value as a number with optional fixed decimals and locale. */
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

    /** Renders the value inside a pill. Pairs with color() for the pill colour. */
    public function badge(bool|Closure $condition = true): static
    {
        $this->badge = $condition;

        return $this;
    }

    /**
     * Colours the value using the shared ADR-0008 vocabulary (primary, danger,
     * gray, success, warning, info).
     */
    public function color(string|Closure|null $color): static
    {
        $this->color = $color;

        return $this;
    }

    /** Truncates the displayed value to a character count with an ellipsis. */
    public function limit(int|Closure $length): static
    {
        $this->limit = $length;

        return $this;
    }

    /** Renders an array value as one line per item. */
    public function listWithLineBreaks(bool|Closure $condition = true): static
    {
        $this->listWithLineBreaks = $condition;

        return $this;
    }

    /** Renders an array value as a bulleted list. Implies listWithLineBreaks in v5. */
    public function bulleted(bool|Closure $condition = true): static
    {
        $this->bulleted = $condition;

        return $this;
    }

    /** Shows only the first N items of an array value. */
    public function limitList(int|Closure|null $limit = 3): static
    {
        $this->limitList = $limit;

        return $this;
    }

    /** Lets the reader expand a list truncated by limitList(). */
    public function expandableLimitedList(bool|Closure $condition = true): static
    {
        $this->expandableLimitedList = $condition;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    protected function entryDisplayProps(): array
    {
        $props = [];

        if (! ($this->badge instanceof Closure) && $this->badge === true) {
            $props['badge'] = true;
        }

        if (! ($this->color instanceof Closure) && $this->color !== null) {
            $props['color'] = $this->color;
        }

        $limit = $this->limit === null ? null : $this->evaluate($this->limit);

        if (is_int($limit) && $limit > 0) {
            $props['limit'] = $limit;
        }

        if ((bool) $this->evaluate($this->listWithLineBreaks)) {
            $props['listWithLineBreaks'] = true;
        }

        if ((bool) $this->evaluate($this->bulleted)) {
            $props['bulleted'] = true;
        }

        $limitList = $this->limitList === null ? null : $this->evaluate($this->limitList);

        if (is_int($limitList) && $limitList > 0) {
            $props['limitList'] = $limitList;

            if ((bool) $this->evaluate($this->expandableLimitedList)) {
                $props['expandableLimitedList'] = true;
            }
        }

        return $props;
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
