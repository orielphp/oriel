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

/**
 * One way a table may be grouped (ADR-0058), following Filament v5's
 * `Tables\Grouping\Group`.
 *
 * WHERE THE TITLE IS DERIVED, which is the decision the whole feature hangs off
 * (D1). A title can come from a closure, and a closure cannot travel on a wire,
 * so title derivation is SERVER work by construction rather than by preference.
 * That settles the rest: if the server must resolve the title anyway, it may as
 * well resolve the boundaries too, and the client is handed finished descriptors
 * instead of the machinery to compute them. Standing rule 10 asks where the work
 * happens rather than whether a method could be named, and here it can only
 * happen in one place.
 *
 * THE KEY AND THE TITLE ARE DIFFERENT THINGS, and Oriel keeps them apart where
 * v5 does not. v5's row loop opens a new group whenever the rendered TITLE
 * changes (`index.blade.php:2019`, v5.7.6) and its collapse state is keyed on the
 * title string too (`toggleCollapseGroup(@js($recordGroupTitle))`), so two
 * adjacent groups that happen to render the same text merge under one header and
 * collapse together. A `getTitleFromRecordUsing()` closure is under no obligation
 * to be injective, so that is reachable rather than theoretical. Here the KEY is
 * identity and the title is only display: boundaries and collapse both ride the
 * key, and two same-titled neighbours render two headers, which is honest even
 * when it looks redundant.
 *
 * WHAT IS NOT PORTED, each for a stated reason rather than by omission:
 *
 *  - `orderQueryUsing()`, v5's author-closure escape into the ordering builder.
 *    Refused on the ADR-0045 standing rule that already refused the same shape
 *    twice (`defaultSort()`'s closure form and `sortable(query:)`): the escape
 *    hatch is your base query. Nothing is lost, because the group order composes
 *    through the ordinary `SortExpression` seam (ADR-0058 D3) which reaches both
 *    of v5's own branches.
 *  - `groupQueryUsing()`, `scopeQueryUsing()`, `scopeQueryByKeyUsing()`. All
 *    three exist in v5 to serve per-group SUMMARY aggregation and across-all-page
 *    group selection, neither of which ships here. Filed with the features that
 *    would read them rather than declared inert, which is the trap the doctrine's
 *    inert-control rule names.
 *  - HALF of `date()`. SHIPPED 2026-09-22 (ADR-0094), and the filing it
 *    replaces was wrong about the blocker: it said the title half "needs a
 *    display-format decision no other Oriel surface has made", and ADR-0066 D2
 *    had already made and shipped one. What ships is v5's two LIVE branches —
 *    the key folds to a day (`Grouping/Group.php:233` at v5.8.4) and the title
 *    formats (`:317`). Its other two, `groupByRaw("date(col)")` at `:343` and
 *    `whereDate()` at `:422`, serve per-group aggregates and a group scope
 *    respectively, so they are filed WITH those two members of this row rather
 *    than written inert here.
 *  - `getDescriptionUsing()`, which v5 marks `@deprecated` in favour of
 *    `getDescriptionFromRecordUsing()`. A deprecated alias is not parity.
 */
final class Group
{
    use EvaluatesClosures;
    use HasDisplayLabel;

    private ?string $column = null;

    private bool $collapsible = false;

    private bool $titlePrefixedWithLabel = true;

    /** Null when this is an ordinary group; a display format string when date(). */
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

    /**
     * The column this group reads, when it differs from the id. The id stays the
     * stable wire and query-string identity, exactly as v5 separates the two.
     */
    public function column(string $column): static
    {
        if (trim($column) === '') {
            throw new InvalidArgumentException(sprintf('The group [%s] cannot be grouped by an empty column.', $this->id));
        }

        $this->column = $column;

        return $this;
    }

    /** Lets the reader fold this group's rows away. Collapse is client state (D5). */
    public function collapsible(bool $condition = true): static
    {
        $this->collapsible = $condition;

        return $this;
    }

    /**
     * Groups a date or datetime column BY ITS DAY (ADR-0094), following v5's
     * name and v5's semantics: two rows an hour apart on the same date are one
     * group where a plain column group would be two.
     *
     * WIDER THAN v5's SIGNATURE BY ONE ARGUMENT, and the argument is what v5
     * reaches for elsewhere. v5's `date(bool)` formats the header through the
     * TABLE's `getDefaultDateDisplayFormat()` (`Grouping/Group.php:323`), a
     * table-level setting Oriel does not have; rather than invent one to serve
     * one member, the format rides the group that uses it. Its vocabulary is
     * the package's only date display vocabulary, not a second one.
     *
     * The default is the ISO day the key already is, so `date()` with no
     * argument reads exactly as the key does and an author who wants words asks
     * for them.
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

    /** v5's default is TRUE, so a header reads "Status: Active" until told otherwise. */
    public function titlePrefixedWithLabel(bool $condition = true): static
    {
        $this->titlePrefixedWithLabel = $condition;

        return $this;
    }

    /**
     * Derives the header's title from the record rather than from the column's
     * raw value. Receives `record` and the resolved `key`.
     */
    public function getTitleFromRecordUsing(Closure $callback): static
    {
        $this->getTitleFromRecordUsing = $callback;

        return $this;
    }

    /** A second line under the title. Receives `record` and the resolved `title`. */
    public function getDescriptionFromRecordUsing(Closure $callback): static
    {
        $this->getDescriptionFromRecordUsing = $callback;

        return $this;
    }

    /** Derives the group's IDENTITY, which is what boundaries and collapse ride. */
    public function getKeyFromRecordUsing(Closure $callback): static
    {
        $this->getKeyFromRecordUsing = $callback;

        return $this;
    }

    public function getId(): string
    {
        return $this->id;
    }

    /** The column read from a record and ordered by, defaulting to the id (v5's rule). */
    public function getColumn(): string
    {
        return $this->column ?? $this->id;
    }

    public function isCollapsible(): bool
    {
        return $this->collapsible;
    }

    protected function stateKey(): string
    {
        return $this->getColumn();
    }

    /**
     * This record's group IDENTITY, as a string. A blank value is its own group
     * rather than an error: "no owner" is a real answer, and it gets the empty
     * key, which is stable and distinct from every populated one.
     *
     * @param  Model|array<string, mixed>  $record
     */
    public function resolveKey(Model|array $record): string
    {
        return $this->keyFromValue($this->getKeyFromRecordUsing !== null
            ? $this->evaluate($this->getKeyFromRecordUsing, ['record' => $record])
            : Arr::get($record, $this->getColumn()));
    }

    /** v5's `isDate()`: whether the key folds to a day. */
    public function isDate(): bool
    {
        return $this->isDate;
    }

    /** Whether the key comes from an author closure, which no SQL can reproduce. */
    public function hasKeyClosure(): bool
    {
        return $this->getKeyFromRecordUsing !== null;
    }

    /**
     * A value's group identity, the half of resolveKey() the grouped summary
     * query shares (ADR-0097 D3), so a key read off a record and one read off a
     * GROUP BY row normalise through one rule.
     *
     * A date value (a cast attribute is one) keys by its day under date() and by
     * its full timestamp otherwise. This used to fall through the non-scalar
     * refusal before the day fold ran, so every row of a model casting its
     * column landed in the blank group (found 2026-09-23).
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

        // The DAY is the identity under date(), which is what makes two rows an
        // hour apart one group. A value the date parser cannot read keeps its
        // own string rather than becoming a silent empty group.
        return $this->isDate ? (self::asDay((string) $value) ?? (string) $value) : (string) $value;
    }

    /** The Y-m-d day of a stored date or datetime, or null when it is neither. */
    private static function asDay(string $value): ?string
    {
        $timestamp = strtotime($value);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    /**
     * The header's finished display title, prefix included. The client renders
     * this verbatim, which is what D1 means by the server owning derivation.
     *
     * @param  Model|array<string, mixed>  $record
     */
    public function resolveTitle(Model|array $record, string $key, string $blankTitle): string
    {
        $title = $this->getTitleFromRecordUsing !== null
            ? $this->evaluate($this->getTitleFromRecordUsing, ['record' => $record, 'key' => $key])
            : $this->defaultTitle($key);

        $title = is_scalar($title) ? (string) $title : '';

        if (trim($title) === '') {
            $title = $blankTitle;
        }

        return $this->titlePrefixedWithLabel
            ? sprintf('%s: %s', $this->getLabel(), $title)
            : $title;
    }

    /**
     * The title a group carries when no closure named one: the key itself,
     * formatted when `date()` asked for a format. An author's own closure wins
     * outright, as it does for every other group.
     */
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
