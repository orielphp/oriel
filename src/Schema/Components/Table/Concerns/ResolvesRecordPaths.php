<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\Display\ResolvesDisplayState;
use Oriel\Oriel\Schema\Support\RelationPath;

/**
 * Dot-path column keys (ADR-0035 amendment, DB2).
 *
 * A column key was a flat attribute name and nothing else: the serializer read
 * `$model->getAttribute($key)`, the sort applied `orderBy($key)`, and the search
 * applied `orWhere($key, 'like', ...)`. That is enough for a table over columns
 * and useless for a table over a JSON payload, which is what Laravel's
 * `notifications` table is: everything worth showing lives inside `data`.
 *
 * A key may now hold a path. One authored key, two resolutions, each in the form
 * its consumer needs:
 *
 *  - DISPLAY walks the path with `data_get`, so it reaches into a cast array and
 *    into a loaded relation alike.
 *  - QUERY compiles the path to the `->` arrow form Laravel's grammar
 *    understands, so `data.title` becomes `data->title` and both SQLite and
 *    MySQL route it through `json_extract`. Verified in the grammars rather than
 *    assumed: `Grammar::isJsonSelector()` fires on any column string containing
 *    `->`, and `orderBy` compiles through the same `wrap()` as `where`, so the
 *    two cannot diverge.
 *
 * Query resolution is defined when the path's HEAD is a JSON-cast attribute on
 * the query model, and, since ADR-0055 D1, when it is a RELATION. The relation
 * arm is what this record's original text refused: "a relation path needs a join
 * strategy, so it stays display only". `RelationPath` is that strategy, and it
 * carries the refusal forward only where an answer genuinely does not exist (a
 * to-many hop under an ORDER, a polymorphic `MorphTo`). What is never done, then
 * or now, is compiling a relation path into `"owner"."name"`, which is what the
 * un-pathed code did and why it produced a SQL error instead of an answer.
 *
 * Summarizers over a path are refused too, and that guard already existed:
 * `AggregateExpression::identifier()` throws on any key that is not a plain
 * identifier, having anticipated "a dotted relation path" by name. Aggregating a
 * JSON-extracted value is a different problem with a different answer per driver
 * (SQLite's `json_extract` returns the raw value where MySQL's is wrapped in
 * `json_unquote`), so it stays refused rather than guessed at.
 */
trait ResolvesRecordPaths
{
    // The DISPLAY half (isPath, resolveRecordState, resolveArrayState) is shared
    // with the infolist Entry family rather than duplicated (ADR-0036 E1). What
    // stays below is the QUERY half, which has no meaning outside a table.
    use ResolvesDisplayState;

    /**
     * The cast types whose stored value is JSON, and therefore the only heads a
     * path can be compiled through. A custom cast class (`AsArrayObject`,
     * `AsCollection`, an application's own `Castable`) is deliberately NOT
     * recognised: `Model::hasCast()` compares against the cast's class string
     * for those, so accepting them would mean maintaining a list of everything
     * that happens to serialize as JSON. Such a column stays display-only, which
     * is the safe half.
     */
    private const array JSON_CAST_TYPES = ['array', 'json', 'object', 'collection'];

    /**
     * The column name to hand a query builder: unchanged for a flat key, and the
     * arrow form for a path. Throws rather than compiling a path the model
     * cannot back, so the failure names the cause instead of arriving later as a
     * driver error about a column that does not exist.
     */
    private function qualifyPathForQuery(string $key): string
    {
        if (! $this->isPath($key)) {
            return $key;
        }

        // A relation path has no column NAME to hand back, so it is refused here
        // rather than compiled to the arrow form. Reaching this with one means
        // the caller wanted a name where only a subquery exists: a fallback
        // chain's second member, or a null order's column (ADR-0055 D1).
        $model = $this->query?->getModel();

        if ($model !== null && ! $this->columnDeclaresJsonPath($key) && RelationPath::heads($model, $key)) {
            throw new InvalidArgumentException(sprintf(
                'The path [%s] reaches a relation on %s, which compiles to a correlated subquery rather than to a column name, so it cannot stand where a name is required: a fallback chain member, or the column of a null order.',
                $key,
                $model::class,
            ));
        }

        $this->assertPathIsQueryable($key, forOrder: false);

        return str_replace('.', '->', $key);
    }

    /**
     * Fails a dot-path column that asks for more than display. Called on the
     * render path so a misconfigured table fails on its first request rather
     * than on the first reader who clicks a sort header.
     *
     * The two capabilities are checked SEPARATELY rather than together, because
     * since ADR-0055 D1 they no longer refuse the same set: a to-many relation
     * path is a legitimate search target and never a legitimate order. Checking
     * them as one condition would have refused a searchable to-many path that
     * works, or admitted a sortable one that cannot.
     */
    private function assertPathColumnsAreQueryable(): void
    {
        foreach ($this->flatColumns as $column) {
            if (! $this->isPath($column->key)) {
                continue;
            }

            if ($column->sortable) {
                $this->assertPathIsQueryable($column->key, forOrder: true);
            }

            if ($column->searchable) {
                $this->assertPathIsQueryable($column->key, forOrder: false);
            }
        }
    }

    /**
     * A path is queryable when its head is a RELATION on the query model
     * (ADR-0055 D1), when it is a JSON-cast attribute, or when the column
     * DECLARES the head JSON-backed through jsonPath() (ADR-0038 Q3).
     *
     * The arms are ordered by how explicit each claim is. An author's own
     * jsonPath() wins outright, which is why declaring it over a relation head
     * still fails: the declaration is then simply wrong, and refusing it names a
     * different fix from the one a missing cast names. A real attribute wins over
     * a relation of the same name next, mirroring v5's own walk. Only then does a
     * relation head resolve, and only then does the cast inference run.
     */
    private function assertPathIsQueryable(string $key, bool $forOrder): void
    {
        $model = $this->query?->getModel();

        if ($model === null) {
            return;
        }

        $head = strtok($key, '.');

        if (! is_string($head)) {
            return;
        }

        if ($this->columnDeclaresJsonPath($key)) {
            if ($model->isRelation($head)) {
                throw new InvalidArgumentException(sprintf(
                    'The column [%s] declares jsonPath(), but [%s] is a relation on %s rather than a JSON column. Drop the declaration and the relation path resolves on its own.',
                    $key,
                    $head,
                    $model::class,
                ));
            }

            return;
        }

        if (RelationPath::heads($model, $key)) {
            RelationPath::for($model, $key, $forOrder);

            return;
        }

        if ($model->hasCast($head, self::JSON_CAST_TYPES)) {
            return;
        }

        throw new InvalidArgumentException(sprintf(
            'The column [%s] is a path over [%s], which is neither a relation nor a JSON cast on %s, so it can be displayed but not sorted or searched. If [%s] really is JSON behind a cast class, which hasCast() cannot see, declare it with jsonPath(); otherwise sort or search a real column instead.',
            $key,
            (string) $head,
            $model::class,
            (string) $head,
        ));
    }

    /**
     * The resolved relation chain for a key, or null when the key is not a
     * relation path at all and the caller should compile it the JSON way.
     *
     * Kept beside `qualifyPathForQuery()` rather than inside it because the two
     * answer in different currencies: a JSON path becomes a column NAME, and a
     * relation path becomes either a correlated subquery or an EXISTS, neither of
     * which a string can carry.
     */
    private function relationPathFor(string $key, bool $forOrder): ?RelationPath
    {
        $model = $this->query?->getModel();

        if ($model === null || ! $this->isPath($key) || $this->columnDeclaresJsonPath($key)) {
            return null;
        }

        return RelationPath::heads($model, $key)
            ? RelationPath::for($model, $key, $forOrder)
            : null;
    }

    /**
     * Whether the column carrying this key declared its head JSON-backed. Keyed
     * by the column rather than by the table, so one table can hold a declared
     * path beside an inferred one.
     */
    private function columnDeclaresJsonPath(string $key): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->key === $key && $column->jsonPath) {
                return true;
            }
        }

        return false;
    }
}
