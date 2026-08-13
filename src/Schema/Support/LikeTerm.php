<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;

/**
 * The one place a reader's search term becomes a LIKE comparison (ADR-0063).
 *
 * THE DEFECT THIS CLOSES. Every search surface in Oriel compared with
 * `where($column, 'like', '%'.$term.'%')`. Two of them escaped the term with
 * `addcslashes($term, '%_\\')` first and two did not, and BOTH were wrong,
 * differently:
 *
 * - unescaped, a reader searching for `%` matched every row, so a search box
 *   doubled as a match-anything;
 * - escaped with no `ESCAPE` clause, the same search matched NOTHING on SQLite,
 *   because SQLite has no default escape character at all, so the backslash was
 *   just a backslash and `\%` matched a literal backslash followed by anything.
 *   MySQL, MariaDb and Postgres take backslash as their own default escape, so
 *   the shipped posture happened to work there and the defect was invisible to
 *   anyone reading only the MySQL behaviour.
 *
 * A term is only escaped for the clause that can read the escape, so the escape
 * and the clause are emitted together here or not at all.
 *
 * WHY `!` AND NOT `\`. The escape character travels as a SQL string literal, and
 * `Grammar::quoteString()` wraps without escaping, so a backslash escape emits
 * the single byte `'\'`. SQLite requires exactly that and rejects the doubled
 * form outright ("ESCAPE expression must be a single character"), while MySQL and
 * MariaDb treat backslash as special INSIDE a string literal, where `'\'` is an
 * escaped quote and therefore an unterminated string. One byte is a syntax error
 * on two drivers and two bytes is a runtime error on another, so a backslash
 * cannot be one portable literal; it would need a per-driver switch. `!` is not
 * special in any of the five drivers' string literals and is a LIKE
 * metacharacter on none of them, so ONE template serves all five — the
 * one-shape-no-driver-branch posture ADR-0045 already chose for null ordering.
 * The escape character is escaped in the term like any other metacharacter, so
 * choosing a printable one costs a reader nothing.
 *
 * The clause is raw because Laravel has no fluent `ESCAPE` affordance on any
 * grammar (verified at v13.24.0: `whereLike()` neither escapes wildcards nor
 * emits the clause). It is NOT raw about the column: `Grammar::wrap()` is the
 * same call `whereBasic()` makes, so a dotted JSON path still compiles to that
 * driver's own arrow form — `json_extract` on SQLite, `json_unquote(json_extract())`
 * on MySQL, `->>` on Postgres, `json_value` on MariaDb and SQL Server. The filing
 * that raised this defect expected a raw clause to lose that compilation; reusing
 * `wrap()` is what keeps it, and the whole template is asserted byte-identical to
 * the fluent form on all five drivers in `tests/LikeEscapeTest.php`.
 */
final class LikeTerm
{
    /**
     * The escape character every Oriel LIKE declares. Public because the tests
     * assert the emitted clause against it rather than against a repeated
     * literal, so the character can move in one edit.
     */
    public const string ESCAPE = '!';

    /**
     * Neutralises the LIKE metacharacters in a reader's term, so the term
     * matches itself.
     *
     * `strtr()` with a map rather than `str_replace()` with two arrays, and the
     * difference is load bearing: `str_replace()` applies its replacements in
     * sequence over the result of the previous one, so a term already carrying
     * the escape character would have the escapes THIS call introduced escaped
     * again by a later pass. `strtr()` makes one pass and never re-examines what
     * it has written.
     *
     * `addcslashes()`, which the two escaping sites used, cannot be reused
     * whatever the escape character is: its charlist selects which characters get
     * escaped but the escape it writes is always a backslash.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public static function escape(string $term, Builder $query): string
    {
        $map = [
            self::ESCAPE => self::ESCAPE.self::ESCAPE,
            '%' => self::ESCAPE.'%',
            '_' => self::ESCAPE.'_',
        ];

        // SQL Server's LIKE has two metacharacters the other four do not: a
        // character range `[abc]` and its negation `[^abc]`, so an unescaped `[`
        // in a term is a live wildcard there and the widening this class exists
        // to stop is still open on that driver. Only `[` needs escaping, because
        // `]` and `^` mean nothing outside a range no unescaped `[` can now open.
        //
        // Conditional on the grammar rather than applied everywhere, because an
        // escape before a character that is NOT a wildcard is documented only for
        // SQLite (verified: the escape is discarded, no error) and SQL Server
        // (cited: same), and is unverified on the other three. Escaping `[`
        // unconditionally would rest on behaviour nothing here has established.
        if ($query->getQuery()->getGrammar() instanceof SqlServerGrammar) {
            $map['['] = self::ESCAPE.'[';
        }

        return strtr($term, $map);
    }

    /**
     * Adds one `column LIKE pattern ESCAPE '!'` comparison to $query.
     *
     * $pattern is an ALREADY ESCAPED term with its wildcards added by the caller,
     * because only the caller knows whether it wants a contains, a starts-with or
     * a bare equality: escaping inside this method would escape the caller's own
     * wildcards along with the reader's.
     *
     * $boolean is passed to `whereRaw()` rather than baked into the SQL, so a
     * negation composes as Laravel's own `and not` boolean and this class never
     * has to reason about NOT's precedence against LIKE.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public static function where(Builder $query, string $column, string $pattern, string $boolean = 'and'): void
    {
        // The predicate is a named Expression rather than an interpolated string,
        // which is both the codebase's own posture for composed SQL and what
        // `whereRaw()`'s literal-string contract asks for: the type is where the
        // boundary statement and the placeholder guard live.
        $query->whereRaw(
            LikeExpression::for($query->getQuery()->getGrammar(), $column),
            [$pattern],
            $boolean,
        );
    }

    /**
     * The contains comparison every search surface wants: escape the term, wrap
     * it in wildcards, compare. Kept beside where() because four of the five
     * call sites want exactly this and would otherwise each repeat the two steps
     * in the right order.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public static function contains(Builder $query, string $column, string $term, string $boolean = 'and'): void
    {
        self::where($query, $column, '%'.self::escape($term, $query).'%', $boolean);
    }
}
