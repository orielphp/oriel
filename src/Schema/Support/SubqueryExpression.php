<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Grammar;
use LogicException;

/**
 * A correlated scalar sub-select, in the WHERE position (ADR-0054 slice 2, the
 * relationship aggregates). The second of the two places Oriel composes SQL
 * rather than binding it, and it exists for the reasons AggregateExpression
 * gives: a named type keeps provenance visible where `whereRaw($composed)`
 * would read like every other raw call.
 *
 * WHAT IS COMPOSED, AND WHAT CANNOT BE. The string is Laravel's OWN `toSql()`
 * for a builder this package assembled: a grammar-wrapped aggregate over an
 * author-declared column, a `from` the related model names, and a `whereColumn`
 * between two keys Eloquent's relation reports. No request value reaches any of
 * those positions, which is the ADR-0011 D3 boundary holding even though SQL is
 * being composed.
 *
 * The construction ENFORCES that rather than asserting it in a comment: a
 * sub-select carrying bindings is refused, because a bound value is exactly the
 * thing this shape cannot carry across into the outer query. Today none of the
 * builders handed here produce one; if a future caller adds a `where` with a
 * value, it fails loudly here instead of silently losing the binding and
 * comparing against the wrong rows.
 *
 * Filament v5 does the same join by hand —
 * `whereRaw("({$subQuery->toSql()}) {$operator} ?", [...$subQuery->getBindings(), $value])`
 * (`CanAggregateRelationships.php:104`, v5.7.6) — which does carry the bindings
 * across, and has no guard because it never needed one.
 */
final readonly class SubqueryExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * @param  Builder<covariant Model>  $query
     */
    public static function make(Builder $query): self
    {
        $bindings = $query->getQuery()->getBindings();

        if ($bindings !== []) {
            throw new LogicException('A sub-select compared in a where position may carry no bindings, because they cannot cross into the outer query here.');
        }

        return new self('('.$query->toSql().')');
    }

    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }
}
