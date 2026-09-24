<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Enums\PaginationMode;

/**
 * The page-size configuration and the request clamp (ADR-0011 D3): a per_page
 * request value is honored only when it is one of the declared options, and
 * clamped to the default otherwise.
 *
 * NAMED FOR v5 SINCE ADR-0055 D3 (BREAKING). `perPageOptions()` and
 * `defaultPerPage()` diverged from `paginationPageOptions()` and
 * `defaultPaginationPageOption()` with no justification recorded anywhere,
 * unlike `prefill()` against `fillForm()`, which ADR-0018 argues for. Standing
 * rule 1 says follow Filament naming where an equivalent exists, so this was a
 * divergence nobody elected, corrected in the one session that also had reason
 * to touch these lines.
 *
 * THE CLAMP IS WHY `'all'` IS SAFE (ADR-0055 D2). An option must be one the
 * author declared before the request can select it, so `?per_page=all` on a
 * table that never offered it resolves to the default like any other unknown
 * value. That is a stronger position than v5's, where the page size is not
 * URL-bound at all but `updatedTableRecordsPerPage()` persists whatever a
 * component payload hands it without re-checking the option list. It is also why
 * `'all'` needs no ceiling of its own: `paginationPageOptions([1000000])` was
 * always expressible and always uncapped, so `'all'` adds a NAME for a
 * capability the declaration already carried rather than a new one.
 */
trait CanPaginateRecords
{
    /**
     * The literal v5 uses for "every matching row on one page"
     * (`Concerns/CanPaginateRecords::paginateTableQuery()`, v5.7.6, where it
     * becomes `perPage: getCountForPagination()`).
     */
    public const string ALL_PAGES = 'all';

    /** @var list<int|'all'> */
    private array $paginationPageOptions = [5, 10, 25, 50];

    /** @var int|'all'|null */
    private int|string|null $defaultPaginationPageOption = null;

    private bool|Closure $hasExtremePaginationLinks = false;

    private bool|Closure $isPaginated = true;

    private PaginationMode|Closure|null $paginationMode = null;

    /**
     * Whether the table paginates at all (v5's `paginated()`, ADR-0071 D2). The
     * whole bar goes as ONE unit, which is v5's shape too: its view derives
     * `$hasPagination` from the runtime TYPE of the record set
     * (`resources/views/index.blade.php:138`, v5.7.6), so the per-page selector
     * and the page links appear and disappear together and there is no way to
     * keep one without the other.
     *
     * THE ARRAY FORM CAN NEVER DISABLE, and that is a port rather than an
     * accident: v5 forwards an array to `paginationPageOptions()` and then hard
     * sets the condition true (`Table/Concerns/CanPaginateRecords.php:62-72`),
     * so `paginated([10, 25])` is a page-size declaration wearing this method's
     * name and re-enables a table that had switched pagination off. The whole
     * signature is ported rather than half of it, and the quirk is documented
     * with the feature instead of being quietly dropped.
     *
     * @param  bool|array<int|string>|Closure  $condition
     */
    public function paginated(bool|array|Closure $condition = true): static
    {
        if (is_array($condition)) {
            $this->paginationPageOptions($condition);
            $condition = true;
        }

        $this->isPaginated = $condition;

        return $this;
    }

    public function isPaginated(): bool
    {
        return (bool) $this->evaluate($this->isPaginated);
    }

    /**
     * The page sizes a reader may choose (v5's `paginationPageOptions()`). The
     * string `'all'` is a legal member and means every matching row; it is NOT
     * in the default list, matching v5, so it exists only where an author wrote
     * it.
     *
     * @param  array<int|string>  $options
     */
    public function paginationPageOptions(array $options): static
    {
        $this->paginationPageOptions = array_values(array_map(
            static fn (int|string $option): int|string => $option === self::ALL_PAGES ? self::ALL_PAGES : (int) $option,
            $options,
        ));

        return $this;
    }

    /**
     * Jump-to-first and jump-to-last controls beside the numbered pager (v5's
     * `extremePaginationLinks()`, ADR-0071).
     *
     * Off by default, which is v5's default (`$hasExtremePaginationLinks =
     * false`, `Table/Concerns/CanPaginateRecords.php:22`, v5.7.6), and
     * Closure-evaluatable as v5's is. It is pager chrome and nothing else: it
     * adds two controls and changes no query, no page bound and no request the
     * numbered pager was not already able to make.
     */
    public function extremePaginationLinks(bool|Closure $condition = true): static
    {
        $this->hasExtremePaginationLinks = $condition;

        return $this;
    }

    public function hasExtremePaginationLinks(): bool
    {
        return (bool) $this->evaluate($this->hasExtremePaginationLinks);
    }

    /**
     * How the table pages its query (ADR-0100 D4, v5's `paginationMode()`).
     * `Simple` and `Cursor` skip the total count, which is their point on a
     * large table, and so draw Previous and Next only, as v5's pager does. A
     * cursor rides the table's own page key as an opaque token, so it is URL
     * state like a page number and namespaces with the table's identity.
     */
    public function paginationMode(PaginationMode|Closure|null $mode): static
    {
        $this->paginationMode = $mode;

        return $this;
    }

    public function getPaginationMode(): PaginationMode
    {
        $mode = $this->evaluate($this->paginationMode);

        return $mode instanceof PaginationMode ? $mode : PaginationMode::Default;
    }

    /**
     * The page size a reader lands on (v5's `defaultPaginationPageOption()`).
     */
    public function defaultPaginationPageOption(int|string $option): static
    {
        $this->defaultPaginationPageOption = $option === self::ALL_PAGES ? self::ALL_PAGES : (int) $option;

        return $this;
    }

    /**
     * v5's derivation for an unset default (ADR-0100 D2): ten when the options
     * offer it, else the first option (`Table/Concerns/CanPaginateRecords.php:107-121`,
     * v5.8.4). A hard-coded ten painted a blank per-page select on any table
     * whose options left it out.
     *
     * @return int|'all'
     */
    public function getDefaultPaginationPageOption(): int|string
    {
        if ($this->defaultPaginationPageOption !== null) {
            return $this->defaultPaginationPageOption;
        }

        return in_array(10, $this->paginationPageOptions, true) ? 10 : ($this->paginationPageOptions[0] ?? 10);
    }

    /**
     * An EXPLICIT default the options do not offer is refused, where v5 falls
     * back to the first option in silence (ADR-0100 D2, the ADR-0084 guard
     * precedent). Only where a select is drawn: with pagination off it is inert.
     */
    private function assertDefaultPageOptionIsOffered(): void
    {
        $default = $this->defaultPaginationPageOption;

        if ($default === null || ! $this->isPaginated() || in_array($default, $this->paginationPageOptions, true)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'The table calls defaultPaginationPageOption(%s), but paginationPageOptions() offers [%s]: the per-page select would show no choice. Add the size to the options or drop the default.',
            var_export($default, true),
            implode(', ', array_map(static fn (int|string $option): string => var_export($option, true), $this->paginationPageOptions)),
        ));
    }

    /**
     * A mode v5 would leave inert is refused, where v5 ignores it in silence
     * (the ADR-0084 guard precedent). Extreme links need a last page, which only
     * the counted pager knows, and a records() source is one request-blind page
     * with nothing to page. Only where a pager is drawn: with pagination off
     * both are inert and this stands down, as the page-option guard does.
     */
    private function assertPaginationModeIsDrawable(): void
    {
        $mode = $this->getPaginationMode();

        if ($mode === PaginationMode::Default || ! $this->isPaginated()) {
            return;
        }

        if ($this->hasExtremePaginationLinks()) {
            throw new LogicException(sprintf(
                'This table pages in %s mode and calls extremePaginationLinks(): jump-to-last needs a last page, which only the default mode counts. Drop one or the other.',
                $mode->value,
            ));
        }

        // A records() closure pages itself, and what it returns is held to the
        // mode once it has run (ADR-0100 D3), since only then is it known.
        if ($this->dataSource !== null) {
            return;
        }

        if ($mode === PaginationMode::Cursor && ($key = $this->firstOrderACursorCannotCarry()) !== null) {
            throw new LogicException(sprintf(
                'This table pages by cursor and can order by [%s], which is not a plain column on the table: a relation or JSON path orders by a subquery or an expression, and Laravel\'s cursor can only carry plain columns. Page this table in simple mode, or order it by a column.',
                $key,
            ));
        }

        if ($this->query === null) {
            throw new LogicException(sprintf(
                'This table sets paginationMode() to %s on a records() source, which serves one request-blind page with nothing to page. Give it a query().',
                $mode->name,
            ));
        }
    }

    /**
     * The first order a cursor could not carry: a sortable column, a declared
     * default or a group that is a path, or an expression rather than a plain
     * column reference. Measured, not assumed: a relation-path sort made
     * `cursorPaginate()` fail with an `array_flip()` error over the subquery's
     * Expression, so a reader clicking that header got a 500.
     */
    private function firstOrderACursorCannotCarry(): ?string
    {
        $expressions = $this->defaultSortExpressions;

        foreach ($this->flatColumns as $column) {
            if ($column->sortable) {
                $expressions[] = $this->columnSortExpression($column->key, 'asc');
            }
        }

        foreach ($expressions as $expression) {
            if (! $expression->isPlainColumnReference() || $this->isPath($expression->primaryColumn())) {
                return $expression->primaryColumn();
            }
        }

        foreach ($this->groups as $group) {
            if ($this->isPath($group->getColumn())) {
                return $group->getColumn();
            }
        }

        return null;
    }

    // THE PAGE AND PAGE-SIZE CLAMPS ARE NOT HERE. `resolvePage()`,
    // `resolvePageOption()` and `pageSizeFor()` live on `Table` beside
    // `serializeQuery()`, because ADR-0016 keeps the
    // ADR-0011 D3 security boundary on the serialization spine by name: "the page
    // and page size are clamped" is one of the three protections it lists. This
    // concern owns the DECLARATION (`paginationPageOptions()` and
    // `defaultPaginationPageOption()`); the spine owns what it does with a
    // reader's claim (moved back 2026-08-18). This list named a third,
    // `paginated()`, which did not exist anywhere in `src/` until ADR-0071's
    // amendment shipped it above; the clamps still live on the spine, and
    // `isPaginated()` is what decides whether the spine reaches them at all
    // (corrected 2026-08-19, and again 2026-08-27 when the seam was built).
    //
    // This comment also said `serializeQuery()` was "their only caller", which
    // stopped being true when saved views shipped: `HasSavedViews.php` calls
    // `resolvePageOption()` to capture a view's per-page. Dropped rather than
    // re-counted, because the boundary is pinned by ADR-0011 D3 BY NAME and
    // never rested on a caller tally — a tally is what kept going stale. Found
    // while re-deriving the Table.php decomposition, which this file forecloses
    // one third of and which measured out to zero lines worth moving
    // (2026-09-04).
}
