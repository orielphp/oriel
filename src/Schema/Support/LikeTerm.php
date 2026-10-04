<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Grammars\SqlServerGrammar;
use Illuminate\Support\Str;

/**
 * The one place a reader's search term becomes a LIKE comparison.
 *
 * An unescaped term lets a search for `%` match every row. Escaping without an `ESCAPE` clause is
 * wrong differently: SQLite has no default escape character, so `\%` matches a literal backslash
 * followed by anything, while MySQL, MariaDB and Postgres default to backslash and hide the
 * defect. So a term is escaped only together with the clause that reads the escape.
 *
 * `!` rather than `\`: the escape travels as a SQL string literal and `Grammar::quoteString()`
 * does not escape it, so a backslash emits `'\'`, which SQLite requires and MySQL and MariaDB read
 * as an escaped quote, an unterminated string. `!` is special in no driver's string literals and
 * is a LIKE metacharacter on none, so one template serves all five. The escape character is
 * escaped in the term like any metacharacter.
 *
 * The clause is raw because Laravel has no fluent `ESCAPE` on any grammar (`whereLike()` neither
 * escapes wildcards nor emits it). The column is not raw: `Grammar::wrap()` is the call
 * `whereBasic()` makes, so a dotted JSON path still compiles to each driver's arrow form, and the
 * template is asserted byte-identical to the fluent form on all five drivers in
 * `tests/LikeEscapeTest.php`.
 */
final class LikeTerm
{
    /**
     * The escape character every Oriel LIKE declares. Public so the tests assert the emitted
     * clause against it and the character can move in one edit.
     */
    public const string ESCAPE = '!';

    /**
     * Neutralises the LIKE metacharacters in a reader's term, so the term matches itself.
     *
     * `strtr()` with a map rather than `str_replace()` with two arrays: `str_replace()` applies
     * replacements in sequence over the previous result, so escapes this call introduced would be
     * escaped again; `strtr()` makes one pass. `addcslashes()` cannot be used, because the escape
     * it writes is always a backslash.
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

        // SQL Server's LIKE has two extra metacharacters, a range `[abc]` and its negation
        // `[^abc]`, so an unescaped `[` is a live wildcard there. Only `[` needs escaping, since
        // `]` and `^` mean nothing outside a range.
        //
        // Conditional on the grammar because escaping a character that is not a wildcard is
        // documented as harmless only for SQLite and SQL Server, and unverified on the other
        // three.
        if ($query->getQuery()->getGrammar() instanceof SqlServerGrammar) {
            $map['['] = self::ESCAPE.'[';
        }

        return strtr($term, $map);
    }

    /**
     * Adds one `column LIKE pattern ESCAPE '!'` comparison to $query.
     *
     * $pattern is an already escaped term with the caller's wildcards added, because only the
     * caller knows whether it wants contains, starts-with or equality; escaping here would escape
     * those wildcards too.
     *
     * $boolean goes to `whereRaw()` rather than into the SQL, so a negation composes as Laravel's
     * `and not` and this class never reasons about NOT's precedence against LIKE.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public static function where(Builder $query, string $column, string $pattern, string $boolean = 'and', bool $lowered = false): void
    {
        // The predicate is a named Expression, which `whereRaw()`'s literal-string contract asks
        // for; the type is where the boundary and the placeholder guard live.
        $query->whereRaw(
            LikeExpression::for($query->getQuery()->getGrammar(), $column, $lowered),
            [$pattern],
            $boolean,
        );
    }

    /**
     * The contains comparison every search surface wants: escape the term, wrap it in wildcards,
     * compare. Most call sites want exactly this and would otherwise repeat the two steps.
     * `$caseInsensitive` compares `lower(column)` against the lowered term, v5's forced case
     * insensitive search, for a driver whose LIKE or collation is case sensitive.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    public static function contains(Builder $query, string $column, string $term, string $boolean = 'and', bool $caseInsensitive = false): void
    {
        self::where($query, $column, '%'.self::escape($caseInsensitive ? self::fold($term, $query) : $term, $query).'%', $boolean, $caseInsensitive);
    }

    /**
     * v5's rule for a search left to default: forced case insensitive on PostgreSQL, whose LIKE is
     * case sensitive, and off elsewhere; an explicit setting wins. The one place the rule lives,
     * so a surface cannot fold under a second one.
     */
    public static function foldsCaseInsensitively(?bool $forced, string $driver): bool
    {
        return $forced ?? $driver === 'pgsql';
    }

    /**
     * Lowers the term as the driver's `lower()` lowers the column. SQLite's folds ASCII only, so a
     * Unicode fold of the term would stop matching a column whose capitals it leaves alone.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     */
    private static function fold(string $term, Builder $query): string
    {
        if ($query->getModel()->getConnection()->getDriverName() !== 'sqlite') {
            return Str::lower($term);
        }

        return strtr($term, 'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz');
    }
}
