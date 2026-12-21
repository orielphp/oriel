<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Closure;
use Illuminate\Http\Request;

/**
 * v5's persist-in-session members, off by default. Oriel keeps the URL the only thing the server
 * reads, so the session remembers the last explicit state and Page replays it into the URL
 * (PersistedTableState). The column manager's state stays in the reader's browser, so there is no
 * persistColumnsInSession().
 */
trait PersistsStateInSession
{
    /** @var array<string, bool|Closure> */
    private array $sessionPersists = [];

    /** @var array<string, string> */
    private array $restoredQuery = [];

    public function persistFiltersInSession(bool|Closure $condition = true): static
    {
        return $this->persistFamilyInSession('filter', $condition);
    }

    public function persistSearchInSession(bool|Closure $condition = true): static
    {
        return $this->persistFamilyInSession('search', $condition);
    }

    public function persistColumnSearchesInSession(bool|Closure $condition = true): static
    {
        return $this->persistFamilyInSession('column_search', $condition);
    }

    public function persistSortInSession(bool|Closure $condition = true): static
    {
        return $this->persistFamilyInSession('sort', $condition);
    }

    public function persistGroupInSession(bool|Closure $condition = true): static
    {
        return $this->persistFamilyInSession('group', $condition);
    }

    public function persistRecordsPerPageInSession(bool|Closure $condition = true): static
    {
        return $this->persistFamilyInSession('per_page', $condition);
    }

    /** Filters, search, column searches, sort, grouping and records per page. Not the page or the tab. */
    public function persistInSession(bool|Closure $condition = true): static
    {
        foreach (['filter', 'search', 'column_search', 'sort', 'group', 'per_page'] as $family) {
            $this->persistFamilyInSession($family, $condition);
        }

        return $this;
    }

    public function persistsFiltersInSession(): bool
    {
        return $this->persistsFamilyInSession('filter');
    }

    public function persistsSearchInSession(): bool
    {
        return $this->persistsFamilyInSession('search');
    }

    public function persistsColumnSearchesInSession(): bool
    {
        return $this->persistsFamilyInSession('column_search');
    }

    public function persistsSortInSession(): bool
    {
        return $this->persistsFamilyInSession('sort');
    }

    public function persistsGroupInSession(): bool
    {
        return $this->persistsFamilyInSession('group');
    }

    public function persistsRecordsPerPageInSession(): bool
    {
        return $this->persistsFamilyInSession('per_page');
    }

    /**
     * @internal Read by PersistedTableState.
     *
     * @return list<string>
     */
    public function sessionPersistedFamilies(): array
    {
        return array_values(array_filter(array_keys($this->sessionPersists), $this->persistsFamilyInSession(...)));
    }

    /**
     * @internal What a silent restore put into the URL's namespace, for the renderer to mirror.
     *
     * @param  array<string, string>  $query
     */
    public function restoredFromSession(array $query): void
    {
        $this->restoredQuery = $query;
    }

    /** @return array<string, string> */
    private function restoredQueryProp(): array
    {
        return $this->restoredQuery;
    }

    /**
     * @internal The families of a request the resolvers accept, each as a saved view would store
     * it. A family whose value resolves to what an empty request resolves to is dropped: an
     * unknown column or option falls back to the default, which is not the reader's choice.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function acceptedSessionFamilies(array $state): array
    {
        $baseline = $this->captureSavedViewParameters([]);
        $accepted = [];

        foreach ($this->sessionPersistedFamilies() as $family) {
            if (! array_key_exists($family, $state)) {
                continue;
            }

            $value = $this->captureSavedViewParameters([$family => $state[$family]])[$family] ?? null;

            if ($value !== null && $value !== ($baseline[$family] ?? null)) {
                $accepted[$family] = $value;
            }
        }

        return $accepted;
    }

    /**
     * @internal The state the request names, a named view expanded and a default view not, since
     * the default is not something the reader chose.
     *
     * @return array{state: array<string, mixed>, view: bool}
     */
    public function sessionStateOf(Request $request): array
    {
        $raw = $this->rawTableState($request);
        $named = is_string($raw['view'] ?? null) && $raw['view'] !== '';

        return ['state' => $named ? $this->expandSavedView($raw) : $raw, 'view' => $named];
    }

    private function persistFamilyInSession(string $family, bool|Closure $condition): static
    {
        $this->sessionPersists[$family] = $condition;

        return $this;
    }

    private function persistsFamilyInSession(string $family): bool
    {
        return (bool) $this->evaluate($this->sessionPersists[$family] ?? false);
    }
}
