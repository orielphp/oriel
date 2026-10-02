<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The OR group behind a declared list of option-search columns, shared by every surface answering
 * a `?search=` against an Eloquent query it resolved itself: the form Select's relationship search
 * and the relation manager's picker.
 *
 * One dialect. v5 keeps two: its form Select passes a declared column into SQL that reads a dot as
 * table qualification and never joins, while its picker qualifies the string first, so
 * `author.name` is broken SQL on one and doubly broken on the other. Oriel resolves a dot as its
 * table search does: a leading segment naming a real relation traverses through `whereRelation`,
 * one naming a JSON-cast attribute compiles to the arrow form, and anything else is refused naming
 * both.
 *
 * The group is one nested `where(...)`, so an OR across columns cannot leak past the caller's
 * sibling constraints. The term is escaped through `LikeTerm`, which v5 does on neither surface.
 */
final class OptionSearch
{
    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $columns
     * @return Builder<covariant Model>
     */
    public static function apply(Builder $query, array $columns, string $search, string $context, bool $caseInsensitive = false): Builder
    {
        if ($columns === [] || $search === '') {
            return $query;
        }

        return $query->where(static function (Builder $group) use ($columns, $search, $context, $caseInsensitive): void {
            $isFirst = true;

            foreach ($columns as $column) {
                self::applyColumn($group, $column, $search, $isFirst, $context, $caseInsensitive);

                $isFirst = false;
            }
        });
    }

    /**
     * @param  Builder<covariant Model>  $group
     */
    private static function applyColumn(Builder $group, string $column, string $search, bool $isFirst, string $context, bool $caseInsensitive): void
    {
        $model = $group->getModel();

        if (RelationPath::heads($model, $column)) {
            $path = RelationPath::for($model, $column, forOrder: false);

            $clause = $isFirst ? 'whereRelation' : 'orWhereRelation';

            // The closure form, because the comparison carries an ESCAPE clause and the
            // four-argument form can only pass an operator. The relation and the boolean stay
            // whereRelation's, so the OR composes as before.
            $attribute = $path->relativeAttribute();

            $group->{$clause}(
                $path->relationName(),
                static function (Builder $related) use ($attribute, $search, $caseInsensitive): void {
                    LikeTerm::contains($related, $attribute, $search, caseInsensitive: $caseInsensitive);
                },
            );

            return;
        }

        LikeTerm::contains(
            $group,
            self::qualify($group, $column, $context),
            $search,
            $isFirst ? 'and' : 'or',
            $caseInsensitive,
        );
    }

    /**
     * Compiles one declared column: qualified against the query's table when flat, the arrow form
     * when it is a dot path whose head is a JSON-cast attribute. The caller has ruled out a
     * relation head, so only the JSON-or-refuse branch remains, mirroring
     * CanSearchRecords::qualifySearchTarget().
     *
     * @param  Builder<covariant Model>  $query
     */
    private static function qualify(Builder $query, string $column, string $context): string
    {
        if (! str_contains($column, '.')) {
            return $query->qualifyColumn($column);
        }

        $model = $query->getModel();
        $head = explode('.', $column, 2)[0];

        if (! $model->hasCast($head, ['array', 'json', 'object', 'collection'])) {
            throw new InvalidArgumentException(sprintf(
                'The %s "%s" is a dot path whose head "%s" is neither a relation nor a JSON-cast attribute on %s, so it cannot compile to SQL. Its leading segment must name a real relation, or a JSON-cast column, on %s.',
                $context,
                $column,
                $head,
                $model::class,
                $model::class,
            ));
        }

        return str_replace('.', '->', $column);
    }
}
