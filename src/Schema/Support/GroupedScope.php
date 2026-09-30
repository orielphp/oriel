<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Runs an app's query scope so that what it adds to the where clause cannot widen the query around
 * it. Eloquent groups a scope's wheres only when they hold an OR, and gives the group the first
 * where's boolean, so a leading orWhere or a raw OR would loosen every constraint before it. The
 * wheres a scope adds become one AND group whatever their shape; their bindings stay in order.
 */
final class GroupedScope
{
    /**
     * @param  Builder<covariant Model>  $query  mutated in place
     * @param  Closure(Builder<covariant Model>): mixed  $scope
     */
    public static function run(Builder $query, Closure $scope): void
    {
        $base = $query->getQuery();
        $before = count($base->wheres);

        $scope($query);

        $added = array_slice($base->wheres, $before);

        if ($added === []) {
            return;
        }

        $group = $base->forNestedWhere();
        $group->wheres = $added;
        $base->wheres = [...array_slice($base->wheres, 0, $before), ['type' => 'Nested', 'query' => $group, 'boolean' => 'and']];
    }

    /**
     * Wraps the wheres a query already holds in one AND group when they hold an OR, so a key or a
     * scope appended after them narrows all of them instead of only the last branch.
     *
     * @param  Builder<covariant Model>  $query  mutated in place
     */
    public static function groupExisting(Builder $query): void
    {
        $base = $query->getQuery();

        if (! in_array('or', array_column($base->wheres, 'boolean'), true)) {
            return;
        }

        $group = $base->forNestedWhere();
        $group->wheres = $base->wheres;
        $base->wheres = [['type' => 'Nested', 'query' => $group, 'boolean' => 'and']];
    }
}
