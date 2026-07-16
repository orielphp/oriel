<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Columns;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * A text column in a Table (ADR-0011). Unlike a field, a column is not a node:
 * it serializes into the table node's `columns` array and formats one cell
 * value at serialization time. Formatting is closure free; the three formatters
 * (date, dateTime, numeric) turn a raw value into its display string on the
 * server, so the wire carries strings and the renderer stays a plain display.
 */
final class TextColumn
{
    private ?string $label = null;

    private bool $sortable = false;

    private bool $searchable = false;

    private ?string $dateFormat = null;

    private bool $numeric = false;

    private ?int $numericDecimals = null;

    private ?string $numericLocale = null;

    private function __construct(private readonly string $key) {}

    /**
     * The make argument is the data key, following Filament where the make
     * argument names the column's attribute.
     */
    public static function make(string $key): self
    {
        return new self($key);
    }

    public function label(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    /**
     * Marks the column a permitted sort target. This is both the header
     * affordance and the ADR-0011 sort whitelist entry. Omitted from the wire
     * when false.
     */
    public function sortable(bool $condition = true): self
    {
        $this->sortable = $condition;

        return $this;
    }

    /**
     * Marks the column part of the table's global search (ADR-0012 D2). Like
     * sortable(), this is both the affordance and the search whitelist entry:
     * the query matches only against columns marked searchable(). Omitted from
     * the wire when false.
     */
    public function searchable(bool $condition = true): self
    {
        $this->searchable = $condition;

        return $this;
    }

    /**
     * Formats the cell as a date. Applied server side at serialization, so the
     * wire carries the formatted string.
     */
    public function date(string $format = 'M j, Y'): self
    {
        $this->dateFormat = $format;

        return $this;
    }

    /**
     * Formats the cell as a date and time. Applied server side at
     * serialization.
     */
    public function dateTime(string $format = 'M j, Y H:i'): self
    {
        $this->dateFormat = $format;

        return $this;
    }

    /**
     * Formats the cell as a number with optional fixed decimals and locale.
     * Applied server side at serialization.
     */
    public function numeric(?int $decimals = null, ?string $locale = null): self
    {
        $this->numeric = true;
        $this->numericDecimals = $decimals;
        $this->numericLocale = $locale;

        return $this;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function isSortable(): bool
    {
        return $this->sortable;
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /**
     * The column's wire object in canonical form: label is omitted when unset,
     * and sortable and searchable are omitted when false.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $column = ['key' => $this->key];

        if ($this->label !== null) {
            $column['label'] = $this->label;
        }

        if ($this->sortable) {
            $column['sortable'] = true;
        }

        if ($this->searchable) {
            $column['searchable'] = true;
        }

        return $column;
    }

    /**
     * Turns a raw cell value into its display value using the column's
     * formatter. A null value stays null; an unformatted column, or a value a
     * formatter cannot apply to (a non date value for date(), a non numeric
     * value for numeric()), returns the value unchanged.
     */
    public function format(mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($this->dateFormat !== null && ($value instanceof DateTimeInterface || is_string($value) || is_int($value) || is_float($value))) {
            return Carbon::parse($value)->format($this->dateFormat);
        }

        if ($this->numeric && is_numeric($value)) {
            return Number::format((float) $value, $this->numericDecimals, locale: $this->numericLocale);
        }

        return $value;
    }
}
