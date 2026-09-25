<?php

declare(strict_types=1);

namespace Oriel\Oriel\Search;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The global search endpoint: a read-only GET on the async-read transport (`?search=`, fetched
 * through the renderer's `useHttp`) returning a grouped payload instead of option pairs.
 *
 * Its security boundary has three layers. The application registers the route itself
 * (`OrielSearch::routes()`), so the guarding middleware group is the application's choice. Per
 * resource, `canGloballySearch()` is the coarse gate, consulted on every request. Per row,
 * `getGlobalSearchEloquentQuery()` is the scope; an application that forgets it leaks every row of
 * that model to anyone who can reach the endpoint, as the docs say.
 *
 * The limit is server-side and unreadable from the request.
 */
final class GlobalSearchController
{
    public function __invoke(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $search = is_string($search) ? trim($search) : '';

        // A blank term returns no categories rather than every record, as v5's component returns
        // null before anything is typed.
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
