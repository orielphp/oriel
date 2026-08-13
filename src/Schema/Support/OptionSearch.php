<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * The OR group behind a declared list of option-search columns (ADR-0061 V2),
 * shared by every surface that answers a `?search=` against an Eloquent query
 * it resolved itself: the form Select's relationship search, and the relation
 * manager's picker.
 *
 * ONE DIALECT, which is the decision this class exists to hold. v5 keeps two:
 * its form Select passes a declared column straight into a SQL expression that
 * reads a dot as table qualification and never joins (`Select.php:1443-1469` at
 * v5.7.6), while its picker qualifies the same string first
 * (`AttachAction.php:260`), so `author.name` is broken SQL on one and doubly
 * broken on the other. Oriel resolves a dot the way its own table search
 * already does (ADR-0051 D3, corrected by ADR-0055 D1): a leading segment that
 * names a real relation traverses through `whereRelation`, one that names a
 * JSON-cast attribute compiles to the arrow form, and anything else is refused
 * naming both possibilities. That is a superset of v5 rather than a departure
 * from it, since it accepts what v5 would emit as SQL no engine can run.
 *
 * The group is a single nested `where(...)`, so an OR across columns cannot
 * leak past the sibling constraints the caller already applied (the scoping
 * ADR-0038 verified for the table's own search). The term is escaped for LIKE
 * metacharacters, which v5 does not do on either surface: an unescaped `%`
 * makes a search for it match every row.
 *
 * The escaping is `LikeTerm`'s as of ADR-0063, and until then it was wrong here
 * rather than merely absent: this class escaped with `addcslashes` and emitted no
 * `ESCAPE` clause, so on SQLite a term containing `%` or `_` matched NOTHING —
 * a different wrong answer from the unescaped one, and one that made a shipped
 * select search silently return no options for those terms. The escape and the
 * clause that can read it now travel together, in one place, for every surface.
 */
final class OptionSearch
{
    /**
     * @param  Builder<covariant Model>  $query
     * @param  list<string>  $columns
     * @return Builder<covariant Model>
     */
    public static function apply(Builder $query, array $columns, string $search, string $context): Builder
    {
        if ($columns === [] || $search === '') {
            return $query;
        }

        return $query->where(static function (Builder $group) use ($columns, $search, $context): void {
            $isFirst = true;

            foreach ($columns as $column) {
                self::applyColumn($group, $column, $search, $isFirst, $context);

                $isFirst = false;
            }
        });
    }

    /**
     * @param  Builder<covariant Model>  $group
     */
    private static function applyColumn(Builder $group, string $column, string $search, bool $isFirst, string $context): void
    {
        $model = $group->getModel();

        if (RelationPath::heads($model, $column)) {
            $path = RelationPath::for($model, $column, forOrder: false);

            $clause = $isFirst ? 'whereRelation' : 'orWhereRelation';

            // The closure form, because the comparison now carries an ESCAPE
            // clause and the four-argument form can only pass an operator. The
            // relation and the boolean stay whereRelation's own, so the OR still
            // composes exactly as it did.
            $attribute = $path->relativeAttribute();

            $group->{$clause}(
                $path->relationName(),
                static function (Builder $related) use ($attribute, $search): void {
                    LikeTerm::contains($related, $attribute, $search);
                },
            );

            return;
        }

        LikeTerm::contains(
            $group,
            self::qualify($group, $column, $context),
            $search,
            $isFirst ? 'and' : 'or',
        );
    }

    /**
     * Compiles one declared column to SQL: qualified against the query's own
     * table when it is a flat attribute, and the arrow form when it is a dot
     * path whose head is a JSON-cast attribute. The caller already ruled out a
     * relation head, so only the JSON-or-refuse branch is left, mirroring
     * CanSearchRecords::qualifySearchTarget() rather than inventing a second
     * answer for the same question.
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
