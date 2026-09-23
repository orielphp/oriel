<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;
use InvalidArgumentException;

/**
 * One aggregate select fragment for the ADR-0034 summary query, and the only
 * place in Oriel that composes SQL rather than binding it.
 *
 * It exists as a named type rather than as a bare `DB::raw()` for two reasons.
 * The first is that a raw helper hides provenance: `selectRaw($composed)` reads
 * identically whether the string came from a class constant or from a request,
 * and this project's one raw-SQL path should not look like every other raw-SQL
 * path. The second is that the identifier guard belongs with the composition it
 * protects, so the check cannot be forgotten at a future call site.
 *
 * What is trusted and why. The aggregate template is a constant declared by a
 * Summarizer subclass, never author data. The column identifier is an author
 * written column key, held to a plain-identifier shape here and then wrapped by
 * the connection's own grammar. The alias is generated from loop positions. No
 * part of this string can originate in a request, which is what keeps the
 * ADR-0011 D3 boundary intact even though the SQL is composed.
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
     * Composes `<aggregate>(<wrapped qualified column>)` with NO alias, for the
     * ADR-0054 slice-2 relationship aggregate, whose sub-select is compared
     * rather than named. The column is qualified there (`tasks.estimate`), so
     * each segment is held to the same plain-identifier shape and the grammar
     * wraps the pair.
     *
     * An alias, when given, is held to the same shape and appended, which is
     * how the per-group summary query selects a date() group's day under its
     * key alias (ADR-0097 D3).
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

    public function getValue(Grammar $grammar): string
    {
        return $this->sql;
    }

    /**
     * Throws loudly rather than sanitizing. A column key is author written, so a
     * key that is not a plain identifier means the author asked for an aggregate
     * over something that cannot be one (an expression, an injected fragment),
     * and silently escaping it would hide that instead of reporting it. A DOTTED
     * path is refused here too and split before it arrives; see scalar().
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
