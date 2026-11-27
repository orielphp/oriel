<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table;

use BackedEnum;
use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayLabel;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;
use Oriel\Oriel\Schema\Support\DateDisplayFormat;
use Oriel\Oriel\Support\Contracts\HasLabel;

/**
 * One way a table may be grouped. Titles can come from closures, which cannot travel, so the
 * server derives titles and boundaries and sends finished descriptors. The key is identity and
 * the title only display: boundaries and collapse follow the key, so two adjacent same-titled
 * groups stay apart.
 *
 * Group order is an ordinary SortExpression and the base query is the escape hatch, so there is
 * no order closure; per-group summaries and group selection are built without author closures,
 * so there are no query closures. `getDescriptionUsing()` is not ported either: v5 marks it
 * `@deprecated` in favour of getDescriptionFromRecordUsing().
 */
final class Group
{
    use EvaluatesClosures;
    use HasDisplayLabel;

    private ?string $column = null;

    private bool|Closure $collapsible = false;

    private bool|Closure $titlePrefixedWithLabel = true;

    private ?string $dateFormat = null;

    private bool $isDate = false;

    private ?Closure $getTitleFromRecordUsing = null;

    private ?Closure $getDescriptionFromRecordUsing = null;

    private ?Closure $getKeyFromRecordUsing = null;

    private function __construct(private readonly string $id) {}

    public static function make(string $id): self
    {
        if (trim($id) === '') {
            throw new InvalidArgumentException('A group requires a non-empty id.');
        }

        return new self($id);
    }

    /** The id stays the wire and query-string identity, as in v5. */
    public function column(string $column): static
    {
        if (trim($column) === '') {
            throw new InvalidArgumentException(sprintf('The group [%s] cannot be grouped by an empty column.', $this->id));
        }

        $this->column = $column;

        return $this;
    }

    /** Collapse is client state. */
    public function collapsible(bool|Closure $condition = true): static
    {
        $this->collapsible = $condition;

        return $this;
    }

    /**
     * Groups by day. Takes a display format; with none the title reads as the ISO day key.
     */
    public function date(string|bool $format = true): static
    {
        if ($format === false) {
            $this->isDate = false;
            $this->dateFormat = null;

            return $this;
        }

        if (is_string($format)) {
            DateDisplayFormat::guard($format);
            $this->dateFormat = $format;
        }

        $this->isDate = true;

        return $this;
    }

    /** On by default, as in v5: "Status: Active". */
    public function titlePrefixedWithLabel(bool|Closure $condition = true): static
    {
        $this->titlePrefixedWithLabel = $condition;

        return $this;
    }

    /** Receives `record` and the resolved `key`. */
    public function getTitleFromRecordUsing(Closure $callback): static
    {
        $this->getTitleFromRecordUsing = $callback;

        return $this;
    }

    /** Receives `record` and the resolved `title`. */
    public function getDescriptionFromRecordUsing(Closure $callback): static
    {
        $this->getDescriptionFromRecordUsing = $callback;

        return $this;
    }

    /** The identity boundaries and collapse follow. */
    public function getKeyFromRecordUsing(Closure $callback): static
    {
        $this->getKeyFromRecordUsing = $callback;

        return $this;
    }

    public function getId(): string
    {
        return $this->id;
    }

    /** Defaults to the id, as in v5. */
    public function getColumn(): string
    {
        return $this->column ?? $this->id;
    }

    public function isCollapsible(): bool
    {
        return (bool) $this->evaluate($this->collapsible);
    }

    #[\Override]
    protected function stateKey(): string
    {
        return $this->getColumn();
    }

    /**
     * A blank value is its own group with the empty key.
     *
     * @param  Model|array<string, mixed>  $record
     */
    public function resolveKey(Model|array $record): string
    {
        return $this->keyFromValue($this->getKeyFromRecordUsing !== null
            ? $this->evaluate($this->getKeyFromRecordUsing, ['record' => $record])
            : Arr::get($record, $this->getColumn()));
    }

    public function isDate(): bool
    {
        return $this->isDate;
    }

    /** No SQL can reproduce it. */
    public function hasKeyClosure(): bool
    {
        return $this->getKeyFromRecordUsing !== null;
    }

    /**
     * Shared with the grouped summary query, so a record's key and a GROUP BY row's key normalise
     * alike. A date value keys by its day under date(), else by its full timestamp.
     */
    public function keyFromValue(mixed $value): string
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        if ($value instanceof DateTimeInterface) {
            $value = $value->format($this->isDate ? 'Y-m-d' : 'Y-m-d H:i:s');
        }

        if ($value === null || $value === '') {
            return '';
        }

        if (! is_scalar($value)) {
            return '';
        }

        // The day is the identity under date(); an unparseable value keeps its own string.
        return $this->isDate ? (self::asDay((string) $value) ?? (string) $value) : (string) $value;
    }

    /** The Y-m-d day of a stored date or datetime, or null when it is neither. */
    private static function asDay(string $value): ?string
    {
        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    /**
     * Rendered verbatim by the client.
     *
     * @param  Model|array<string, mixed>  $record
     */
    public function resolveTitle(Model|array $record, string $key, string $blankTitle): string
    {
        $title = $this->getTitleFromRecordUsing !== null
            ? $this->evaluate($this->getTitleFromRecordUsing, ['record' => $record, 'key' => $key])
            : Arr::get($record, $this->getColumn());

        // An enum case titles its group with its label, as v5's resolveTitle() does.
        $title = match (true) {
            $title instanceof HasLabel => $title->getLabel(),
            $this->getTitleFromRecordUsing === null => $this->defaultTitle($key),
            default => $title,
        };

        $title = is_scalar($title) ? (string) $title : '';

        if (trim($title) === '') {
            $title = $blankTitle;
        }

        return (bool) $this->evaluate($this->titlePrefixedWithLabel)
            ? sprintf('%s: %s', $this->getLabel(), $title)
            : $title;
    }

    /** The key, formatted under date(); an author closure wins. */
    private function defaultTitle(string $key): string
    {
        if (! $this->isDate || $this->dateFormat === null || $key === '') {
            return $key;
        }

        $timestamp = strtotime($key);

        return $timestamp === false ? $key : date($this->dateFormat, $timestamp);
    }

    /**
     * @param  Model|array<string, mixed>  $record
     */
    public function resolveDescription(Model|array $record, string $title): ?string
    {
        if ($this->getDescriptionFromRecordUsing === null) {
            return null;
        }

        $description = $this->evaluate($this->getDescriptionFromRecordUsing, ['record' => $record, 'title' => $title]);

        if (! is_scalar($description)) {
            return null;
        }

        $description = (string) $description;

        return $description === '' ? null : $description;
    }
}
