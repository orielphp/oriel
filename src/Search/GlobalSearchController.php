<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The global search endpoint (ADR-0052 D3): a read-only GET under ADR-0018 D3
 * containment, riding the ADR-0031 async-read transport (`?search=`, fetched
 * through the renderer's `useHttp`) with a grouped payload instead of option
 * pairs.
 *
 * ADR-0031 deferred a GENERIC non-resource resolution endpoint precisely because
 * it would need its own security boundary. This endpoint is that case, so the
 * boundary is stated rather than assumed, and it is three layered things:
 *
 * 1. The application registers this route itself (`OrielSearch::routes()`), so
 *    the middleware group guarding it is the application's choice, exactly as
 *    for every resource route.
 * 2. Per resource, `canGloballySearch()` is the coarse gate, and it is consulted
 *    on every request rather than cached with the registry.
 * 3. Per row, `getGlobalSearchEloquentQuery()` is the scope. This is the one an
 *    application forgets, and forgetting it leaks every row of that model to
 *    anyone who can reach the endpoint. The docs say so in those words.
 *
 * The limit is server-side and unreadable from the request: a client cannot ask
 * for the table.
 */
final class GlobalSearchController
{
    public function __invoke(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';

        // A blank term returns no categories rather than every record, matching
        // v5, whose Livewire component returns null before anything is typed.
        if ($search === '') {
            return new JsonResponse(['groups' => []]);
        }

        $groups = [];

        foreach (SearchRegistry::searchable() as $resource) {
            $results = $resource::getGlobalSearchResults($search);

            if ($results === []) {
                continue;
            }

            $groups[] = [
                'label' => $resource::getPluralModelLabel(),
                'results' => array_map(
                    static fn (GlobalSearchResult $result): array => $result->toArray(),
                    $results,
                ),
            ];
        }

        return new JsonResponse(['groups' => $groups]);
    }
}
