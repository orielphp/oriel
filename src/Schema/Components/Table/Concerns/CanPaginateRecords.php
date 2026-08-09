<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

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
    private array $paginationPageOptions = [10, 25, 50];

    /** @var int|'all' */
    private int|string $defaultPaginationPageOption = 10;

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
     * The page size a reader lands on (v5's `defaultPaginationPageOption()`).
     */
    public function defaultPaginationPageOption(int|string $option): static
    {
        $this->defaultPaginationPageOption = $option === self::ALL_PAGES ? self::ALL_PAGES : (int) $option;

        return $this;
    }

    /**
     * The requested page number, floored at 1 (ADR-0011 D3 bounds the upper end
     * against the paginator's own last page).
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     */
    private function resolvePage(array $state): int
    {
        $raw = $state['page'] ?? null;

        return max(1, is_scalar($raw) ? (int) $raw : 1);
    }

    /**
     * The selected page OPTION, taken from the request only when it is one of
     * the declared options, and clamped to the default otherwise (ADR-0011 D3).
     *
     * Returns the option rather than a row count, because `'all'` cannot become
     * a count until the filtered total is known, which is one query later.
     *
     * @param  array<string, mixed>  $state  This table's slice of the query string (ADR-0037 T1).
     * @return int|'all'
     */
    private function resolvePageOption(array $state): int|string
    {
        $raw = $state['per_page'] ?? null;

        if ($raw === self::ALL_PAGES) {
            return in_array(self::ALL_PAGES, $this->paginationPageOptions, true)
                ? self::ALL_PAGES
                : $this->defaultPaginationPageOption;
        }

        $requested = is_scalar($raw) ? (int) $raw : 0;

        return in_array($requested, $this->paginationPageOptions, true) ? $requested : $this->defaultPaginationPageOption;
    }

    /**
     * The row count one page holds, which is what the paginator needs.
     *
     * FLOORED AT 1, and that is not defensive tidiness. `'all'` resolves to the
     * filtered total, an empty table's total is zero, and Laravel's
     * `LengthAwarePaginator::lastPage()` divides by the page size — so a zero
     * would throw `DivisionByZeroError` on an empty table the moment a reader
     * chose "All". v5 has the same shape and no floor.
     */
    private function pageSizeFor(int|string $option, int $total): int
    {
        return $option === self::ALL_PAGES ? max(1, $total) : max(1, (int) $option);
    }
}
