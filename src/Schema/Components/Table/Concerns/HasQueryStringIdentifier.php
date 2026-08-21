<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The table's optional query string identity, and the ONE place a table's
 * request state is read (ADR-0037 T1).
 *
 * Two tables on one page collided on the shared `sort`, `page`, `per_page`,
 * `search`, and `filter[...]` keys. ADR-0011 D1 recorded that collision as a
 * known deferral and reserved the table's id as "the hook that a namespacing
 * scheme will use". This is that scheme, and the id is deliberately NOT the
 * hook after all: namespacing is opt-in through a separate identifier, so a
 * table that never asks for one keeps today's bare spatie-compatible keys and
 * every shipped URL is untouched. That is what makes this additive.
 *
 * The method name is Filament v5's, `queryStringIdentifier()`, verified live on
 * `Filament\Tables\Table\Concerns\HasQueryStringIdentifier`. The ENCODING is
 * not v5's, and the divergence is deliberate rather than careless: v5 namespaces
 * exactly ONE key, the paginator's page name, by prefixing and ucfirst-ing it
 * (`postsRelationManagerPage`).
 *
 * CORRECTED 2026-08-21 (ADR-0069). This docblock previously said v5's sort,
 * search and filter state "never reach the URL at all, living as Livewire
 * component properties that at most persist to the session". That is FALSE, and
 * it was false when written rather than decayed: `Resources/Pages/ListRecords.php`
 * re-declares `reordering`, `filters`, `grouping`, `search`, `sort` and `tab` with
 * `#[Url(as: ...)]` (lines 33-55), and `ManageRelatedRecords.php` does the same
 * (54-76), both present at v5.5.1 and v5.6.7 as well as at v5.7.6.
 *
 * THE CONCLUSION SURVIVES, and the real reason is this: v5's identifier has
 * exactly ONE consumer in the entire monorepo, the paginator's page name
 * (`Concerns/CanPaginateRecords.php:91` via
 * `getIdentifiedTableQueryStringPropertyNameFor()`), and it never needed more
 * because only the ONE page-level component gets URL binding at all. A
 * `RelationManager` gets none. So v5 has no shape to inherit for the other four
 * families, and inventing four camelCase prefixes to match a scheme built for one
 * key would still buy nothing. Oriel puts all five in the URL by doctrine
 * (ADR-0011 D1) and namespaces all five, which is where the two genuinely differ.
 *
 * The encoding is therefore a nested bracket, `tasks[sort]=-due_at`, which
 * Laravel parses natively into a nested array. That is what lets the whole
 * namespace resolve in ONE read: the state bag below is either the request's
 * own query array or the array under the identifier, and every resolver
 * downstream reads the same shape either way. There is no second code path for
 * the namespaced case, which is the property that keeps the two cases from
 * drifting.
 */
trait HasQueryStringIdentifier
{
    private ?string $queryStringIdentifier = null;

    /**
     * Namespaces this table's query string parameters under one key, so a
     * second table on the same page keeps its own page, sort, search, and
     * filter state. Passing null restores the bare keys.
     *
     * Refused at construction when the identifier could not round-trip: an
     * empty string is not a namespace, and a bracket in the identifier would
     * nest a second level that the reader below would never look under.
     */
    public function queryStringIdentifier(?string $identifier): static
    {
        if ($identifier !== null && ($identifier === '' || str_contains($identifier, '[') || str_contains($identifier, ']'))) {
            throw new InvalidArgumentException(sprintf(
                'The query string identifier "%s" is not usable: it must be a non-empty string containing no brackets.',
                $identifier,
            ));
        }

        $this->queryStringIdentifier = $identifier;

        return $this;
    }

    public function getQueryStringIdentifier(): ?string
    {
        return $this->queryStringIdentifier;
    }

    /**
     * This table's slice of the request's query string: the whole query bag
     * when the table is unnamespaced, or just the array beneath its identifier
     * when it is not.
     *
     * Every request read in the table goes through here. A namespaced table
     * that receives a non-array under its key (`?tasks=oops`) reads as having
     * no state rather than throwing, because a malformed query string is a
     * client-supplied value and the ADR-0011 D3 boundary already drops anything
     * it cannot whitelist.
     *
     * SAVED VIEWS EXPAND HERE (ADR-0069), which is why this docblock says "every
     * request read in the table goes through here" and means it. A request naming
     * a view, or naming no state at all where a default view exists, has that
     * view's stored parameters SEEDED into the slice before any resolver sees it.
     * Putting the expansion at the single read is what keeps render and
     * resolution identical: the same expanded state serializes the page and
     * resolves a bulk action's matching set (ADR-0022), so there is no second
     * path and nothing to keep in step. `rawTableState()` below is the
     * un-expanded slice, for the two questions that are ABOUT the difference.
     *
     * @return array<string, mixed>
     */
    private function tableState(Request $request): array
    {
        return $this->expandSavedView($this->rawTableState($request));
    }

    /**
     * This table's slice of the query string exactly as the request carried it,
     * with no saved view expanded into it.
     *
     * Two callers, and both are asking about the difference between what the
     * reader stated and what the view supplied: whether the reader has overridden
     * a family the view sets (which makes the view "modified" rather than clean),
     * and whether a family the view supplied failed to resolve (which is drift
     * rather than an override). A third would be a smell, because everything else
     * in the table wants the expanded state.
     *
     * @return array<string, mixed>
     */
    private function rawTableState(Request $request): array
    {
        if ($this->queryStringIdentifier === null) {
            return $request->query();
        }

        $state = $request->query($this->queryStringIdentifier);

        return is_array($state) ? $state : [];
    }

    /**
     * The paginator's page name for this table. Only reaches URLs the paginator
     * generates itself, which Oriel does not serialize (it emits the pagination
     * numbers and the client builds its own links), but keeping it namespaced
     * means a host that does reach for those URLs gets a correct one.
     */
    private function pageParameterName(): string
    {
        return $this->queryStringIdentifier === null
            ? 'page'
            : "{$this->queryStringIdentifier}[page]";
    }
}
