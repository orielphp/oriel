<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * The trashed-state filter (ADR-0080): show live records, all records, or only
 * deleted ones. v5's `Filament\Tables\Filters\TrashedFilter`, ported.
 *
 * A FACTORY rather than a subclass, and the shape is forced rather than
 * preferred: `TernaryFilter` is `final`, as every concrete filter here is, so
 * v5's `class TrashedFilter extends TernaryFilter` has no expression in Oriel.
 * ADR-0076 settled this pattern for the same collision, where `Country` is a
 * final factory returning a configured `Select`; this is its second instance
 * and its first outside the field hierarchy. What an author sees is that the
 * returned object IS a `TernaryFilter`, so every setter stays available and a
 * `->label()` after `make()` overrides the default rather than being refused.
 *
 * WHY v5's `baseQuery()` HALF IS ABSENT HERE, measured rather than dropped.
 * v5 pairs its three state closures with
 * `baseQuery(fn ($q) => $q->withoutGlobalScopes([SoftDeletingScope::class]))`
 * (`TrashedFilter.php:33-35` at v5.8.1). That call is structural to v5 rather
 * than to soft deletes: v5 applies every filter's clauses inside a nested
 * `$query->where(function (Builder $query) { ... })` group
 * (`tables/src/Concerns/HasFilters.php:188`), and a global-scope removal
 * performed inside a nested group applies to the sub-builder rather than to
 * the query that carries the scope, so v5 has to hoist it onto the outer query
 * through a separate seam. Oriel applies each filter directly to the outer
 * builder with no grouping (`Table/Concerns/HasFilters.php:260-271`), and all
 * three of Laravel's own macros already call `withoutGlobalScope($this)`
 * themselves (`SoftDeletingScope.php:129`, `:144`, `:163`), so the removal
 * lands on the real query and a base-query seam would be redundant. Verified
 * against the installed framework source, not inferred from v5's shape.
 *
 * The three states follow v5 exactly: true is with-trashed, false is
 * only-trashed, blank is without-trashed. Blank being a REAL branch rather than
 * "no filter" is what makes `appliesWhenAbsent()` true on the returned filter,
 * so the default list is scoped to live records even when the reader has
 * touched nothing — which is the behaviour that makes the filter safe to add to
 * an existing table.
 */
final class TrashedFilter
{
    use ResolvesChrome;

    public const string DEFAULT_NAME = 'trashed';

    /**
     * @param  string  $name  The filter's wire name, defaulting to v5's own
     *                        `getDefaultName()` so a ported URL keeps working.
     */
    public static function make(string $name = self::DEFAULT_NAME): TernaryFilter
    {
        return TernaryFilter::make($name)
            ->label(self::chrome('tables.trashed_label'))
            ->trueLabel(self::chrome('tables.trashed_with'))
            ->falseLabel(self::chrome('tables.trashed_only'))
            ->placeholder(self::chrome('tables.trashed_without'))
            ->queries(
                true: static fn (Builder $query): Builder => self::unscoped($query),
                false: static fn (Builder $query): Builder => self::unscoped($query)->whereNotNull(self::deletedAtColumn($query)),
                blank: static fn (Builder $query): Builder => self::unscoped($query)->whereNull(self::deletedAtColumn($query)),
            )
            // v5's chip is the bare label, with no filter-label prefix
            // (`TrashedFilter.php:39-49` at v5.8.4), and reads the labels live
            // so a relabelled filter's chip follows it.
            ->indicateUsing(static fn (array $state, TernaryFilter $filter): array => match ($state['value'] ?? null) {
                '1' => [Indicator::make($filter->getTrueLabel())],
                '0' => [Indicator::make($filter->getFalseLabel())],
                default => [],
            });
    }

    /**
     * The three branches are spelled out against typed builder primitives
     * rather than through Laravel's `withTrashed()` / `onlyTrashed()` /
     * `withoutTrashed()` macros, and the reason is the analysis posture rather
     * than taste. Those three are MACROS registered by `SoftDeletingScope`, so
     * they do not exist on `Builder` as far as static analysis is concerned,
     * and level 9 runs here at a zero baseline with no suppressions (the same
     * posture ADR-0045 records for the ordering composer). Calling
     * `withoutGlobalScope()` and a null comparison is what each macro does
     * internally, verified line by line against the installed framework
     * (`SoftDeletingScope.php:129`, `:144`, `:163`), so the emitted SQL is the
     * same and the type checker can see all of it.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private static function unscoped(Builder $query): Builder
    {
        return $query->withoutGlobalScope(SoftDeletingScope::class);
    }

    /**
     * The model's own deleted-at column, qualified, refusing loudly on a model
     * that does not soft-delete at all.
     *
     * PAST v5 HERE, deliberately (the parity doctrine's floor-not-ceiling
     * clause). v5's TrashedFilter on a non-soft-deleting model calls macros
     * that were never registered and dies with PHP's own "undefined method"
     * from deep inside the query pipeline. Naming the model and the trait at
     * the point of use is the same failure, said usefully.
     *
     * The column is read from the model rather than assumed to be
     * `deleted_at`, because `DELETED_AT` is overridable and a model that
     * renamed it would otherwise be filtered on a column it does not have.
     *
     * @param  Builder<covariant Model>  $query
     */
    private static function deletedAtColumn(Builder $query): string
    {
        $model = $query->getModel();

        if (! method_exists($model, 'getQualifiedDeletedAtColumn')) {
            throw new InvalidArgumentException(sprintf(
                'TrashedFilter needs a model that soft-deletes, but %s does not use the SoftDeletes trait, so it has no deleted-at column to filter on.',
                $model::class,
            ));
        }

        return $model->getQualifiedDeletedAtColumn();
    }
}
