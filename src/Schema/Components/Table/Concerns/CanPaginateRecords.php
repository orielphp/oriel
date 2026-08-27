<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;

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

    private bool|Closure $hasExtremePaginationLinks = false;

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
     * The page size a reader lands on (v5's `defaultPaginationPageOption()`).
     */
    public function defaultPaginationPageOption(int|string $option): static
    {
        $this->defaultPaginationPageOption = $option === self::ALL_PAGES ? self::ALL_PAGES : (int) $option;

        return $this;
    }

    // THE PAGE AND PAGE-SIZE CLAMPS ARE NOT HERE. `resolvePage()`,
    // `resolvePageOption()` and `pageSizeFor()` live on `Table` beside
    // `serializeQuery()`, which is their only caller, because ADR-0016 keeps the
    // ADR-0011 D3 security boundary on the serialization spine by name: "the page
    // and page size are clamped" is one of the three protections it lists. This
    // concern owns the DECLARATION (`paginationPageOptions()` and
    // `defaultPaginationPageOption()`); the spine owns what it does with a
    // reader's claim (moved back 2026-08-18). This list named a third,
    // `paginated()`, which does not exist anywhere in `src/`: disabling
    // pagination wholesale is the `missing` parity row ADR-0055 D3 held out of
    // scope, so the comment was promising a seam no election has built
    // (corrected 2026-08-19).
}
