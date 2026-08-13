<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\QueryBuilder;

use Illuminate\Database\Eloquent\Builder;
use Oriel\Oriel\Schema\Components\Fields\TextInput;
use Oriel\Oriel\Schema\Support\LikeTerm;

/**
 * A text column and the four ways v5 compares one (ADR-0054 D1), in v5's own
 * registration order: contains, starts with, ends with, equals
 * (`Constraints/TextConstraint.php:18-32`, v5.7.6).
 *
 * v5's `equals` compiles to `like $text` with no wildcards rather than to `=`
 * (`TextConstraint/Operators/EqualsOperator.php:95`, v5.7.6). Reproduced
 * deliberately: on MySQL's default collation the two agree, and switching to
 * `=` would make the operator case-SENSITIVE where v5's is not, which is a
 * behaviour change wearing a tidiness argument. Recorded rather than silently
 * "fixed".
 *
 * The LIKE wildcards in a submitted value are escaped, which v5 does not do:
 * a value of `%` reaches v5's `where(..., 'like', "%%%")` and matches every
 * row, so a contains-rule the author offered as a substring search doubles as
 * a match-anything. That is a widening the D2 boundary exists to stop.
 *
 * The escaping goes through `LikeTerm` as of ADR-0063, and it had to: this class
 * escaped with `addcslashes` and emitted no `ESCAPE` clause, so on SQLite it
 * closed the widening by matching NOTHING instead — a rule the author offered as
 * a substring search returned an empty set for any value carrying `%` or `_`.
 */
final class TextConstraint extends Constraint
{
    protected function defaultOperators(): array
    {
        return [
            self::like('contains', 'text.contains.label', 'text.contains.inverse_label', static fn (string $t): string => "%{$t}%"),
            self::like('startsWith', 'text.starts_with.label', 'text.starts_with.inverse_label', static fn (string $t): string => "{$t}%"),
            self::like('endsWith', 'text.ends_with.label', 'text.ends_with.inverse_label', static fn (string $t): string => "%{$t}"),
            self::like('equals', 'text.equals.label', 'text.equals.inverse_label', static fn (string $t): string => $t),
        ];
    }

    protected function isFilledOperator(): Operator
    {
        return SharedOperators::isFilled(emptyStringIsBlank: true);
    }

    /**
     * @param  callable(string): string  $pattern
     */
    private static function like(string $name, string $labelKey, string $inverseLabelKey, callable $pattern): Operator
    {
        return Operator::make(
            $name,
            $labelKey,
            $inverseLabelKey,
            [Setting::make('text', SettingKind::Text, static fn (Constraint $constraint): TextInput => TextInput::make('text')->required())],
            static function (Builder $query, string $column, array $settings, bool $inverse) use ($pattern): Builder {
                $text = $settings['text'];
                assert(is_string($text));

                // The pattern's own wildcards are added AFTER the escape, so a
                // startsWith of `50%` escapes the reader's percent and keeps the
                // one this operator appends.
                $value = $pattern(LikeTerm::escape($text, $query));

                // `and not` is whereNot()'s own boolean, so the negation composes
                // exactly as it did rather than putting NOT into the raw SQL.
                LikeTerm::where($query, $column, $value, $inverse ? 'and not' : 'and');

                return $query;
            },
        );
    }
}
