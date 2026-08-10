<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\Display\HasDisplayLabel;
use Oriel\Oriel\Schema\Concerns\EvaluatesClosures;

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
 *  - `date()`. Filed: the key half is two lines, but the TITLE half needs a
 *    display-format decision (which format, whose locale, which translation key)
 *    that no other Oriel surface has made yet, and inventing one here to serve
 *    sugar would settle it in the wrong record.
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
        $value = $this->getKeyFromRecordUsing !== null
            ? $this->evaluate($this->getKeyFromRecordUsing, ['record' => $record])
            : Arr::get($record, $this->getColumn());

        if ($value instanceof BackedEnum) {
            $value = $value->value;
        }

        if ($value === null || $value === '') {
            return '';
        }

        return is_scalar($value) ? (string) $value : '';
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
            : $key;

        $title = is_scalar($title) ? (string) $title : '';

        if (trim($title) === '') {
            $title = $blankTitle;
        }

        return $this->titlePrefixedWithLabel
            ? sprintf('%s: %s', $this->getLabel(), $title)
            : $title;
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
