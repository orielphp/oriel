<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use InvalidArgumentException;
use LogicException;
use Oriel\Oriel\Schema\Enums\PaginationMode;

/**
 * Page-size declaration under v5's names. A requested per_page counts only when declared, else the
 * default, which is why `'all'` is safe: it must be declared first (v5 persists whatever a
 * component payload hands it). `'all'` needs no ceiling: a huge declared option was always
 * expressible.
 */
trait CanPaginateRecords
{
    /** v5's literal for every matching row on one page. */
    public const string ALL_PAGES = 'all';

    /** @var list<int|'all'>|Closure */
    private array|Closure $paginationPageOptions = [5, 10, 25, 50];

    /** @var int|'all'|Closure|null */
    private int|string|Closure|null $defaultPaginationPageOption = null;

    private bool|Closure $hasExtremePaginationLinks = false;

    private bool|Closure $isPaginated = true;

    private PaginationMode|Closure|null $paginationMode = null;

    /**
     * v5's paginated(): the whole bar goes as one unit. As in v5, the array form declares page
     * sizes and re-enables pagination; it never disables.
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
     * `'all'` is a legal member, not in the default list, as in v5. A Closure resolves wherever the
     * options are read, with no record.
     *
     * @param  array<int|string>|Closure  $options
     */
    public function paginationPageOptions(array|Closure $options): static
    {
        $this->paginationPageOptions = $options instanceof Closure
            ? $options
            : array_values(array_map(self::normalizePageOption(...), $options));

        return $this;
    }

    /**
     * The declared page sizes, a Closure resolved.
     *
     * @return list<int|'all'>
     */
    private function resolvedPaginationPageOptions(): array
    {
        $options = $this->evaluate($this->paginationPageOptions);

        if (! is_array($options)) {
            throw new InvalidArgumentException(sprintf('The paginationPageOptions() closure on the table "%s" must resolve to an array of page sizes, got %s.', $this->id, get_debug_type($options)));
        }

        /** @var list<int|'all'> */
        return array_values(array_map(
            static fn (mixed $option): int|string => is_int($option) || is_string($option) ? self::normalizePageOption($option) : throw new InvalidArgumentException('A page size is an integer or "all".'),
            $options,
        ));
    }

    /** @return int|'all' */
    private static function normalizePageOption(int|string $option): int|string
    {
        return $option === self::ALL_PAGES ? self::ALL_PAGES : (int) $option;
    }

    /** v5's extremePaginationLinks(), off by default: two controls, no query change. */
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
     * v5's paginationMode(). Simple and Cursor skip the count and draw Previous and Next only. A
     * cursor rides the table's page key as an opaque token.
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

    public function defaultPaginationPageOption(int|string|Closure $option): static
    {
        $this->defaultPaginationPageOption = $option instanceof Closure ? $option : self::normalizePageOption($option);

        return $this;
    }

    /**
     * v5's derivation: 10 when offered, else the first option.
     *
     * @return int|'all'
     */
    public function getDefaultPaginationPageOption(): int|string
    {
        $declared = $this->declaredDefaultPaginationPageOption();

        if ($declared !== null) {
            return $declared;
        }

        $options = $this->resolvedPaginationPageOptions();

        return in_array(10, $options, true) ? 10 : ($options[0] ?? 10);
    }

    /** @return int|'all'|null */
    private function declaredDefaultPaginationPageOption(): int|string|null
    {
        $default = $this->evaluate($this->defaultPaginationPageOption);

        return is_int($default) || is_string($default) ? self::normalizePageOption($default) : null;
    }

    /**
     * An explicit default the options do not offer is refused (v5 silently takes the first); only
     * where a select is drawn.
     */
    private function assertDefaultPageOptionIsOffered(): void
    {
        $default = $this->declaredDefaultPaginationPageOption();
        $options = $this->resolvedPaginationPageOptions();

        if ($default === null || ! $this->isPaginated() || in_array($default, $options, true)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'The table calls defaultPaginationPageOption(%s), but paginationPageOptions() offers [%s]: the per-page select would show no choice. Add the size to the options or drop the default.',
            var_export($default, true),
            implode(', ', array_map(static fn (int|string $option): string => var_export($option, true), $options)),
        ));
    }

    /**
     * Refused where v5 is silently inert: extreme links need a last page (the counted pager), and
     * a records() source has nothing to page. Only where a pager is drawn.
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

        // A records() closure's result is checked once it has run.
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
     * A cursor cannot carry a relation-path or expression order: `cursorPaginate()` fails over the
     * subquery with an `array_flip()` error.
     */
    private function firstOrderACursorCannotCarry(): ?string
    {
        $expressions = $this->defaultSortExpressions;

        foreach ($this->flatColumns as $column) {
            if ($column->sortable) {
                array_push($expressions, ...$this->columnSortExpressions($column->key, 'asc'));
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

    // The page and page-size clamps live on Table, beside serializeQuery(): they are part of the
    // security boundary. This trait owns only the declaration.
}
