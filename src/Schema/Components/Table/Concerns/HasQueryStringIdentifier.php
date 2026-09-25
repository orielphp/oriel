<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * The optional query-string identity, and the one place a table's request state is read. Two
 * tables on one page would share `sort`, `page`, `per_page`, `search` and `filter[...]`; an
 * identifier namespaces all five as a nested bracket (`tasks[sort]=-due_at`), which Laravel parses
 * natively, so resolvers read one shape either way. Opt-in, so an unnamed table keeps bare keys.
 * v5's name; v5 namespaces only the paginator's page key, since only its page components bind
 * state to the URL.
 */
trait HasQueryStringIdentifier
{
    private ?string $queryStringIdentifier = null;

    /**
     * Null restores the bare keys. Refused: an empty string, and a bracket, which would nest a
     * level nothing reads.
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
     * The whole query bag, or the array under the identifier. A non-array under the key
     * (`?tasks=oops`) reads as no state. Saved views expand here, into the slice before any
     * resolver sees it, so render and resolution see the same state; rawTableState() is the
     * unexpanded slice.
     *
     * @return array<string, mixed>
     */
    private function tableState(Request $request): array
    {
        return $this->expandSavedView($this->rawTableState($request));
    }

    /**
     * As the request carried it. Two callers, both about the difference from the view: an override
     * (the view becomes modified) and a failed family (drift). Everything else wants the expanded
     * state.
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
     * Only reaches paginator-generated URLs, which Oriel does not serialize; namespaced so a host
     * that uses them gets a correct one.
     */
    private function pageParameterName(): string
    {
        return $this->queryStringIdentifier === null
            ? 'page'
            : "{$this->queryStringIdentifier}[page]";
    }
}
