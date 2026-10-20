<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Filters;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\ResolvesChrome;

/**
 * The trashed-state filter: live records, all records, or only deleted ones, v5's
 * `Filament\Tables\Filters\TrashedFilter`.
 *
 * A factory rather than a subclass, because `TernaryFilter` is final, as every concrete filter is,
 * so v5's `extends TernaryFilter` has no expression here (the `Country` factory returning a
 * `Select` is the same pattern). The returned object is a `TernaryFilter`, so every setter stays
 * available and a `->label()` after `make()` overrides the default. Its defaults land before
 * `TernaryFilter::configureUsing()` runs, as v5's setUp() precedes configure(), so an application
 * default wins over them.
 *
 * v5 pairs its three closures with `baseQuery(fn ($q) =>
 * $q->withoutGlobalScopes([SoftDeletingScope::class]))` because it applies every filter inside a
 * nested `where(function ...)` group, where a scope removal would hit the sub-builder. Oriel
 * applies each filter directly to the outer builder, and Laravel's three macros call
 * `withoutGlobalScope($this)` themselves, so no base-query seam is needed.
 *
 * The three states follow v5: true is with-trashed, false only-trashed, blank without-trashed.
 * Blank is a real branch, so `appliesWhenAbsent()` is true and the default list is scoped to live
 * records when the reader has touched nothing, which makes the filter safe to add to an existing
 * table.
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
        return TernaryFilter::makeWith($name, static fn (TernaryFilter $filter): TernaryFilter => $filter
            ->label(self::chrome('tables.trashed_label'))
            ->trueLabel(self::chrome('tables.trashed_with'))
            ->falseLabel(self::chrome('tables.trashed_only'))
            ->placeholder(self::chrome('tables.trashed_without'))
            ->queries(
                true: static fn (Builder $query): Builder => self::unscoped($query),
                false: static fn (Builder $query): Builder => self::unscoped($query)->whereNotNull(self::deletedAtColumn($query)),
                blank: static fn (Builder $query): Builder => self::unscoped($query)->whereNull(self::deletedAtColumn($query)),
            )
            // v5's chip is the bare label, with no filter-label prefix, and reads the labels live
            // so a relabelled filter's chip follows it.
            ->indicateUsing(static fn (array $state, TernaryFilter $filter): array => match ($state['value'] ?? null) {
                '1' => [Indicator::make($filter->getTrueLabel())],
                '0' => [Indicator::make($filter->getFalseLabel())],
                default => [],
            }));
    }

    /**
     * The branches use typed builder primitives rather than Laravel's `withTrashed()`,
     * `onlyTrashed()` and `withoutTrashed()`, which are macros registered by `SoftDeletingScope`
     * and invisible to static analysis at level 9. `withoutGlobalScope()` and a null comparison
     * are what each macro does internally, so the SQL is the same and the type checker sees all of
     * it.
     *
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private static function unscoped(Builder $query): Builder
    {
        return $query->withoutGlobalScope(SoftDeletingScope::class);
    }

    /**
     * The model's own deleted-at column, qualified, refusing loudly on a model that does not
     * soft-delete. v5 calls unregistered macros there and dies with "undefined method" deep in the
     * query pipeline; naming the model and the trait at the point of use is the same failure, said
     * usefully. Read from the model rather than assumed `deleted_at`, since `DELETED_AT` is
     * overridable.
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
