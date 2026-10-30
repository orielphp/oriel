<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Oriel\Oriel\Schema\Concerns\Display\ResolvesDisplayState;
use Oriel\Oriel\Schema\Support\RelationPath;

/**
 * Dot-path column keys. Display walks the path with data_get (a cast array or a loaded relation).
 * Query compiles it to Laravel's `->` arrow form (`data.title` becomes `data->title`), which where
 * and orderBy wrap alike. Query resolution needs the head to be a JSON-cast attribute or a
 * relation (through RelationPath, refused for a to-many hop in an order and for MorphTo).
 * Summarizers over a path are refused: JSON extraction aggregates differently per driver.
 */
trait ResolvesRecordPaths
{
    // The display half is shared with the infolist entries; this is the query half.
    use ResolvesDisplayState;

    /**
     * Only the built-in JSON casts: a custom cast class (AsArrayObject, AsCollection, a Castable)
     * cannot be recognised by hasCast(), so such a column stays display-only.
     */
    private const array JSON_CAST_TYPES = ['array', 'json', 'object', 'collection'];

    /**
     * Unchanged for a flat key, the arrow form for a path; a path the model cannot back throws
     * with the cause.
     */
    private function qualifyPathForQuery(string $key): string
    {
        if (! $this->isPath($key)) {
            return $key;
        }

        // A relation path has no column name, only a subquery.
        $model = $this->query?->getModel();

        if ($model !== null && ! $this->columnDeclaresJsonPath($key) && RelationPath::heads($model, $key)) {
            throw new InvalidArgumentException(sprintf(
                'The path [%s] reaches a relation on %s, which compiles to a correlated subquery rather than to a column name, so it cannot stand where a name is required: a fallback chain member, or the column of a null order.',
                $key,
                $model::class,
            ));
        }

        $this->assertPathIsQueryable($key, forOrder: false);

        $arrow = str_replace('.', '->', $key);

        // The head is the model's own JSON column, so it carries the model's table: a joined
        // table, or a select alias of the same name, would otherwise make it ambiguous.
        return $model === null ? $arrow : $model->qualifyColumn($arrow);
    }

    /**
     * On the render path, so a misconfigured table fails on its first request. Search and order
     * are checked separately: a to-many path is a valid search target and never a valid order.
     */
    private function assertPathColumnsAreQueryable(): void
    {
        foreach ($this->flatColumns as $column) {
            if ($column->sortable) {
                foreach ($column->sortColumns ?? [$column->key] as $path) {
                    if ($this->isPath($path)) {
                        $this->assertPathIsQueryable($path, forOrder: true);
                    }
                }
            }

            if ($column->searchable && $this->isPath($column->key)) {
                $this->assertPathIsQueryable($column->key, forOrder: false);
            }
        }
    }

    /**
     * Queryable when the column declares jsonPath(), when the head is a real attribute that is
     * JSON-cast, or when it is a relation, in that order (an attribute beats a same-named relation,
     * as in v5).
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
     * Separate from qualifyPathForQuery(): a JSON path becomes a column name, a relation path a
     * subquery or EXISTS.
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

    /** Per column, so a declared path and an inferred one can coexist. */
    private function columnDeclaresJsonPath(string $key): bool
    {
        foreach ($this->flatColumns as $column) {
            if ($column->jsonPath && in_array($key, $column->jsonPathTargets(), true)) {
                return true;
            }
        }

        return false;
    }
}
