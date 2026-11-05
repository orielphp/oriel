<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * One aggregate select fragment for the summary query, where Oriel composes SQL rather than
 * binding it.
 *
 * A named type rather than a bare `DB::raw()`: `selectRaw($composed)` reads the same whether the
 * string came from a constant or a request, and the identifier guard belongs with the composition
 * it protects so no future call site can forget it.
 *
 * The aggregate template is a constant from a Summarizer subclass, never author data. The column
 * is an author-written key held to a plain-identifier shape and wrapped by the connection's
 * grammar. The alias is generated from loop positions. No part can originate in a request.
 */
final readonly class AggregateExpression implements Expression
{
    private function __construct(private string $sql) {}

    /**
     * Composes `<aggregate>(<wrapped column>) as <wrapped alias>`.
     *
     * @param  string  $template  a sprintf template such as "sum(%s)", declared by a Summarizer
     */
    public static function make(Grammar $grammar, string $template, string $column, string $alias): self
    {
        return new self(
            sprintf($template, $grammar->wrap(self::identifier($column))).' as '.$grammar->wrap(self::identifier($alias)),
        );
    }

    /**
     * Composes `<aggregate>(<wrapped qualified column>)` with no alias, for a relationship
     * aggregate, whose sub-select is compared rather than named. The column is qualified
     * (`tasks.estimate`), so each segment is held to the plain-identifier shape and the grammar
     * wraps the pair. An alias, when given, is held to the same shape and appended, as the
     * per-group summary query selects a date() group's day under its key alias.
     *
     * @param  string  $template  a sprintf template such as "sum(%s)"
     */
    public static function scalar(Grammar $grammar, string $template, string $qualifiedColumn, ?string $alias = null): self
    {
        $wrapped = implode('.', array_map(
            static fn (string $segment): string => $grammar->wrap(self::identifier($segment)),
            explode('.', $qualifiedColumn),
        ));

        $sql = sprintf($template, $wrapped);

        return new self($alias === null ? $sql : $sql.' as '.$grammar->wrap(self::identifier($alias)));
    }

    #[\Override]
    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }

    /**
     * Throws rather than sanitizing: a column key is author-written, so one that is not a plain
     * identifier asks for an aggregate over something that cannot be one, and escaping it would
     * hide that. A dotted path is refused too, split before it arrives; see scalar().
     */
    private static function identifier(string $name): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The column "%s" cannot be summarized: a summarized column key must be a plain identifier.',
                $name,
            ));
        }

        return $name;
    }
}
