<?php

declare(strict_types=1);

namespace Oriel\Oriel\Support;

use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Oriel\Oriel\Schema\Components\Table;

/**
 * Table state in the session. The session remembers the last explicit state of a table that opts
 * in, and the URL stays the only thing the server reads: a fresh arrival is redirected once to the
 * URL carrying the remembered state, and a table's own visit (marked with a header) writes what
 * the URL says and forgets a family it no longer carries. A reload that is not the table's own,
 * as a region or relation manager table's first fetch is, restores silently and names what it
 * restored, so the renderer can make the address true.
 */
final class PersistedTableState
{
    public const string OWN_VISIT_HEADER = 'X-Oriel-Table';

    public const string MOUNT_HEADER = 'X-Oriel-Mount';

    public static function sessionKey(string $path, string $tableId): string
    {
        return 'oriel.tables.'.sha1(trim($path, '/')).'.'.$tableId;
    }

    /**
     * `$mounts` says whether a table is being drawn for the first time by this partial reload (a
     * deferred table or region the renderer named in X-Oriel-Mount). Anything else that is partial
     * and not the table's own visit is a table already on screen: a poll or a reload must neither
     * restore into it nor write, or another tab's state would bleed in.
     *
     * @param  list<Table>  $tables
     * @param  Closure(Table): bool  $mounts
     */
    public static function apply(Request $request, array $tables, Closure $mounts): void
    {
        // A prefetch is not a visit: it must not write, and a redirect would be cached for a click that may never come.
        if (! $request->isMethod('GET') || ! $request->hasSession() || $request->header('Purpose') === 'prefetch') {
            return;
        }

        $partial = $request->hasHeader('X-Inertia-Partial-Component');
        $redirect = [];

        foreach ($tables as $table) {
            $families = $table->sessionPersistedFamilies();

            if ($families === []) {
                continue;
            }

            $key = self::sessionKey($request->path(), $table->deferredLoadingKey());
            $identifier = $table->getQueryStringIdentifier();
            ['state' => $state, 'view' => $named] = $table->sessionStateOf($request);
            $accepted = $table->acceptedSessionFamilies($state);
            $writes = $named || $request->header(self::OWN_VISIT_HEADER) === $table->deferredLoadingKey();

            if ($partial && ! $writes && ! $mounts($table)) {
                continue;
            }

            $remembered = $writes ? [] : $table->acceptedSessionFamilies(self::stored($request, $key));
            $restore = array_diff_key($remembered, $state);
            $kept = [...$restore, ...$accepted];

            $kept === [] ? $request->session()->forget($key) : $request->session()->put($key, $kept);

            if ($restore === []) {
                continue;
            }

            if ($partial) {
                $table->restoredFromSession(self::overlay($request, $identifier, $restore));
            } else {
                $redirect[] = [$identifier, $restore];
            }
        }

        if ($redirect !== []) {
            $query = $request->query->all();

            foreach ($redirect as [$identifier, $restore]) {
                $query = $identifier === null ? [...$query, ...$restore] : [...$query, $identifier => [...(array) ($query[$identifier] ?? []), ...$restore]];
            }

            throw new HttpResponseException(redirect($request->url().'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986)));
        }
    }

    /** @return array<string, mixed> */
    private static function stored(Request $request, string $key): array
    {
        $stored = $request->session()->get($key);

        return is_array($stored) ? array_filter($stored, is_string(...), ARRAY_FILTER_USE_KEY) : [];
    }

    /**
     * Into the request's own bag, which every read of the table's state and every call URL the page
     * builds goes through. Returns the namespaced keys the table now answers to, flat as a query
     * string spells them.
     *
     * @param  array<string, mixed>  $restore
     * @return array<string, string>
     */
    private static function overlay(Request $request, ?string $identifier, array $restore): array
    {
        $query = $request->query->all();
        $merged = $identifier === null ? [...$query, ...$restore] : [...$query, $identifier => [...(array) ($query[$identifier] ?? []), ...$restore]];
        $request->query->replace($merged);

        $flat = [];

        foreach (explode('&', http_build_query($identifier === null ? $restore : [$identifier => $restore], '', '&', PHP_QUERY_RFC3986)) as $pair) {
            [$name, $value] = array_map(rawurldecode(...), explode('=', $pair, 2));
            $flat[$name] = $value;
        }

        ksort($flat);

        return $flat;
    }
}
